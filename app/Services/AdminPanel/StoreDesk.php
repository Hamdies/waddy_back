<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\CentralLogics\StoreLogic;
use App\Mail\VendorSelfRegistration;
use App\Mail\VendorStatus;
use App\Models\Admin;
use App\Models\BusinessSetting;
use App\Models\DisbursementDetails;
use App\Models\Item;
use App\Models\Module;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreNote;
use App\Models\StoreSchedule;
use App\Models\StoreWallet;
use App\Models\TempProduct;
use App\Models\Vendor;
use App\Models\VendorEmployee;
use App\Models\WithdrawRequest;
use App\Models\Zone;
use App\Scopes\StoreScope;
use App\Services\StoreDocumentService;
use App\Services\StoreHours;
use App\Services\StorePushService;
use App\Services\StoreTeamService;
use App\Support\StoreWords;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use MatanYadaev\EloquentSpatial\Objects\Point;

/**
 * Stores as Waddy works with them (AD-5): the list, those that want to join, adding one,
 * switching one off, and the numbers on its page. People of one zone see that zone.
 */
class StoreDesk
{
    public const PER_PAGE = 30;
    public const SHOWS = ['all', 'on', 'paused', 'off', 'angry', 'ending'];
    public const SORTS = ['orders', 'new', 'name'];

    /** From how many complaints in a week a store stands out (S4, S5). */
    public const COMPLAINTS = 3;

    // ------------------------------------------------------------------ the list

    /** Stores that joined; those that want to are applications. */
    public static function joined(): Builder
    {
        return Store::whereHas('vendor', fn ($q) => $q->where('status', 1))->whereHas('module', fn ($q) => $q->whereIn('module_type', ['food', 'grocery']));
    }

    /** @param  array{show: string, kind: ?string, zone: ?int, typed: string}  $with */
    public static function filtered(array $with): Builder
    {
        return self::shown(self::joined(), $with['show'])
            ->when(Scope::ids($with['kind'] ?? ''), fn ($q, $ids) => $q->whereIn('module_id', $ids))
            ->when($with['zone'], fn ($q, $zone) => $q->where('zone_id', $zone))
            ->when($with['typed'] !== '', fn ($q) => self::named($q, $with['typed']));
    }

    public static function page(array $with, string $sort): LengthAwarePaginator
    {
        $page = self::sorted(self::filtered($with), $sort)->paginate(self::PER_PAGE)->withQueryString();
        $angry = self::complaints($page->pluck('id'));
        $ending = self::ending();

        return $page->through(fn (Store $store) => self::row($store) + ['angry' => $angry[$store->id] ?? 0, 'ending' => $ending[$store->id] ?? null]);
    }

    public static function sorted(Builder $query, string $sort): Builder
    {
        $query->with(['module', 'zone'])->withCount(['orders as month' => fn ($q) => $q->withoutGlobalScopes()->where('created_at', '>=', now()->subDays(30))]);

        return match ($sort) {
            'name' => $query->orderBy('name'), 'new' => $query->orderByDesc('id'), default => $query->orderByDesc('month')->orderBy('name'),
        };
    }

    public static function row(Store $store): array
    {
        return ['id' => $store->id, 'name' => $store->name, 'phone' => $store->phone, 'logo' => $store->getRawOriginal('logo') ? $store->logo_full_url : null, 'kind' => self::kind($store->module_id), 'zone' => $store->zone?->display_name ?: $store->zone?->name,
            'month' => (int) $store->month, 'rating' => self::rating($store), 'commission' => $store->comission === null ? null : (float) $store->comission, 'plan' => $store->store_business_model !== 'commission', 'state' => self::state($store)];
    }

    /** Switched off by Waddy, closed or paused at the moment, or on. */
    public static function state(Store $store): string
    {
        return !$store->status ? 'off' : ($store->active ? 'on' : 'paused');
    }

    /** @return array<string, int> how many each filter shows */
    public static function counts(): array
    {
        return array_combine(self::SHOWS, array_map(fn ($show) => self::shown(self::joined(), $show)->count(), self::SHOWS));
    }

    private static function shown(Builder $query, string $show): Builder
    {
        return match ($show) {
            'on' => $query->where('status', 1)->where('active', 1),
            'paused' => $query->where('status', 1)->where('active', 0),
            'off' => $query->where('status', 0),
            'angry' => $query->whereIn('id', self::angry()->keys()),
            'ending' => $query->whereIn('id', self::ending()->keys()),
            default => $query,
        };
    }

    /** By name in both languages, phone, or who owns it. */
    public static function named(Builder $query, string $typed): Builder
    {
        $like = '%' . addcslashes($typed, '%_\\') . '%';

        return $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)
            ->orWhereIn('id', DB::table('translations')->select('translationable_id')->where('translationable_type', Store::class)->where('key', 'name')->where('value', 'like', $like))
            ->orWhereIn('vendor_id', DB::table('vendors')->select('id')->where(fn ($q) => $q->whereRaw("CONCAT(f_name, ' ', COALESCE(l_name, '')) LIKE ?", [$like])->orWhere('phone', 'like', $like)->orWhere('email', 'like', $like))));
    }

    /** S5: refunds asked for in the last seven days, by store. */
    public static function complaints(iterable $stores): Collection
    {
        return self::refunds()->whereIn('orders.store_id', $stores)->pluck('many', 'store')->map(fn ($many) => (int) $many);
    }

    /** Stores with many of them, the most first. */
    public static function angry(): Collection
    {
        return self::refunds()->havingRaw('COUNT(*) >= ?', [self::COMPLAINTS])->orderByDesc('many')->pluck('many', 'store')->map(fn ($many) => (int) $many);
    }

    private static function refunds(): \Illuminate\Database\Query\Builder
    {
        return Refund::query()->join('orders', 'orders.id', '=', 'refunds.order_id')->where('refunds.created_at', '>=', now()->subWeek())->toBase()->groupBy('orders.store_id')->selectRaw('orders.store_id AS store, COUNT(*) AS many');
    }

    /** S6: the paper that ends first, by store. */
    public static function ending(): Collection
    {
        $kept = request()->attributes; // a page asks more than once
        if (!$kept->has('papers-ending')) {
            $kept->set('papers-ending', StoreDocumentService::ending()->keyBy(fn ($each) => $each['store']->id));
        }

        return $kept->get('papers-ending');
    }

    /** Stars out of five and how many gave them; the column counts the reviews of each star. */
    public static function rating(Store $store): ?array
    {
        $stars = json_decode((string) $store->getRawOriginal('rating'), true) ?: [];
        $many = array_sum($stars);

        return $many ? [round(array_sum(array_map(fn ($star, $count) => (int) $star * $count, array_keys($stars), $stars)) / $many, 1), $many] : null;
    }

    // -------------------------------------------------------------- applications

    public static function applications(string $show, string $typed = ''): Builder
    {
        return Store::whereHas('vendor', fn ($q) => $show === 'refused' ? $q->where('status', 0) : $q->whereNull('status'))
            ->with(['module', 'zone', 'vendor'])->when($typed !== '', fn ($q) => self::named($q, $typed))->orderBy('id', $show === 'refused' ? 'desc' : 'asc');
    }

    /** What to look at before saying yes. @return list<array{0: string, 1: string}> tone and words */
    public static function look(Store $store): array
    {
        $vendor = $store->vendor;
        $twin = fn (string $table, string $column, ?string $value, int $own) => $value ? DB::table($table)->where($column, $value)->where('id', '!=', $own)->exists() : false;
        $day = $store->tin_expire_date ? Carbon::parse($store->tin_expire_date) : null;

        return array_values(array_filter([
            !self::inZone($store) ? ['bad', __('admin.look_zone')] : null,
            $twin('stores', 'phone', $store->phone, $store->id) || $twin('stores', 'name', $store->getRawOriginal('name'), $store->id) ? ['warm', __('admin.look_twin')] : null,
            !$store->tin ? ['warm', __('admin.look_tax')] : ($day?->isPast() ? ['warm', __('admin.look_tax_old', ['date' => self::day($day)])] : null),
            !$store->getRawOriginal('logo') ? ['warm', __('admin.look_logo')] : null,
            !$vendor?->email ? ['warm', __('admin.look_email')] : null,
        ]));
    }

    /**
     * Yes or no to a store that wants to join; a refused one can still get a yes.
     * False when somebody else decided meanwhile.
     */
    public static function decide(Store $store, bool $yes, ?float $commission = null): bool
    {
        $done = DB::transaction(function () use ($store, $yes, $commission) {
            $vendor = Vendor::lockForUpdate()->find($store->vendor_id);
            $now = $vendor?->getRawOriginal('status');
            if (!$vendor || (int) $now === 1 || (!$yes && $now !== null)) {
                return false;
            }
            $vendor->status = $yes ? 1 : 0;
            $vendor->save();
            if (!$yes) {
                return true;
            }
            $store->status = 1;
            if ($plan = $store->store_sub_update_application) {
                $days = $plan->is_trial == 1 ? BusinessSetting::where('key', 'subscription_free_trial_days')->value('value') : ($plan->is_trial == 0 ? $plan->validity : 1);
                $plan->update(['expiry_date' => Carbon::now()->addDays((int) ($days ?? 1))->format('Y-m-d'), 'status' => 1]);
                $store->store_business_model = 'subscription';
            } elseif ($store->store_business_model !== 'commission') {
                $store->store_business_model = 'commission'; // stopped before the last step of signing up: without it no customer would see the store
            }
            $store->comission = $commission;
            $store->save();

            return true;
        });
        if ($done) {
            $wants = Helpers::getNotificationStatusData('store', $yes ? 'store_registration_approval' : 'store_registration_deny', 'mail_status');
            self::mail($store, $wants && Helpers::get_mail_status($yes ? 'approve_mail_status_store' : 'deny_mail_status_store') == '1', fn ($name) => new VendorSelfRegistration($yes ? 'approved' : 'denied', $name));
        }

        return $done;
    }

    private static function mail(Store $store, bool $wanted, callable $mail): void
    {
        $vendor = $store->vendor;
        if ($wanted && config('mail.status') && $vendor?->email) {
            rescue(fn () => Mail::to($vendor->email)->send($mail(trim("$vendor->f_name $vendor->l_name"))));
        }
    }

    // --------------------------------------------------------------- a new store

    /** The kinds of store Waddy adds: Food, Grocery, Pets. */
    public static function kinds(): Collection
    {
        return Module::where('status', 1)->whereIn('module_type', ['food', 'grocery'])->orderBy('id')->get();
    }

    /** Food, Grocery, Pets: what the admin calls a kind everywhere. */
    public static function kind(?int $module): string
    {
        return __('admin.kind_' . (Scope::code($module) ?: 'other'));
    }

    /** A day without a time, such as the last day of a paper. */
    public static function day(string|\DateTimeInterface $day): string
    {
        return Carbon::parse($day)->locale(app()->getLocale())->translatedFormat('j F Y');
    }

    /** The zone a place is in, within what this person works with. */
    public static function zoneAt(float $latitude, float $longitude, ?int $rather = null): ?Zone
    {
        $zones = Zone::where('status', 1)->whereContains('coordinates', new Point($latitude, $longitude, POINT_SRID))->orderBy('id')->get(['id', 'name', 'display_name']);

        return $zones->firstWhere('id', $rather) ?? $zones->first();
    }

    private static function inZone(Store $store): bool
    {
        return is_numeric($store->latitude) && is_numeric($store->longitude) && self::zoneAt((float) $store->latitude, (float) $store->longitude, $store->zone_id)?->id === $store->zone_id;
    }

    /** Adds the owner and the store together, open for work at once. @param  array<string, ?UploadedFile>  $pictures */
    public static function add(array $said, Zone $zone, array $pictures): Store
    {
        return DB::transaction(function () use ($said, $zone, $pictures) {
            $vendor = new Vendor();
            $vendor->forceFill(['f_name' => $said['f_name'], 'l_name' => $said['l_name'] ?? null, 'email' => $said['email'], 'phone' => $said['phone'], 'password' => bcrypt($said['password']), 'status' => 1])->save();

            $store = new Store();
            $store->forceFill([
                'phone' => $said['phone'], 'email' => $said['email'], 'vendor_id' => $vendor->id, 'zone_id' => $zone->id, 'module_id' => $said['kind'], 'latitude' => (string) $said['latitude'], 'longitude' => (string) $said['longitude'],
                'delivery_time' => '30-40 min', 'comission' => $said['commission'] ?? null, 'store_business_model' => 'commission', 'status' => 1,
                'tin' => $said['tin'] ?? null, 'tin_expire_date' => $said['tin_expire_date'] ?? null,
            ]);
            foreach (['logo' => 'store/', 'cover_photo' => 'store/cover/'] as $picture => $folder) {
                $store->$picture = ($pictures[$picture] ?? null) ? Helpers::upload($folder, 'png', $pictures[$picture]) : null;
            }
            $store->name = $said['name_en'] ?: $said['name_ar'];
            $store->save();
            foreach (['name', 'address'] as $field) {
                StoreWords::write($store, $field, ['en' => $said["{$field}_en"] ?? '', 'ar' => $said["{$field}_ar"] ?? '']);
            }
            $store->save();
            if (!StoreHours::has($store->load('module'))) {
                StoreLogic::insert_schedule($store->id);
            }

            return $store;
        });
    }

    // ------------------------------------------------------------- one store's page

    /** The numbers and the lines on top of the page. */
    public static function overview(Store $store): array
    {
        $orders = fn () => Order::withoutGlobalScopes()->where('store_id', $store->id)->where('created_at', '>=', now()->subDays(30));
        $all = $orders()->toBase()->selectRaw("COUNT(*) AS many, SUM(order_status = 'delivered') AS done, SUM(order_status = 'canceled') AS gone, SUM(CASE WHEN order_status = 'delivered' THEN order_amount ELSE 0 END) AS sold")->first();
        $wallet = StoreWallet::where('vendor_id', $store->vendor_id)->first();
        $items = Item::withoutGlobalScopes()->where('store_id', $store->id);

        return [
            'orders' => (int) $all->many, 'delivered' => (int) $all->done, 'canceled' => (int) $all->gone, 'sold' => (float) $all->sold, 'rating' => self::rating($store),
            'latest' => Order::withoutGlobalScopes()->where('store_id', $store->id)->orderByDesc('id')->limit(5)->get(['id', 'order_status', 'order_amount', 'created_at']),
            'items' => (clone $items)->count(), 'shown' => (clone $items)->where('status', 1)->count(), 'asked' => TempProduct::withoutGlobalScope(StoreScope::class)->where('store_id', $store->id)->where('is_rejected', 0)->count(),
            'balance' => $wallet ? round($wallet->total_earning - $wallet->total_withdrawn - $wallet->pending_withdraw - $wallet->collected_cash, 2) : 0.0, 'cash' => (float) $wallet?->collected_cash, 'waiting' => (float) $wallet?->pending_withdraw,
            'tips' => self::tips($store, (clone $items)->where('status', 1)->exists()),
        ];
    }

    /** What is not right with this store. @return list<array{tone: string, title: string, about: string, tab: ?string}> */
    private static function tips(Store $store, bool $sells): array
    {
        $tip = fn (string $tone, string $key, ?string $tab, array $with = []) => ['tone' => $tone, 'title' => __("admin.tip_$key", $with), 'about' => __("admin.tip_{$key}_about", $with), 'tab' => $tab];
        $angry = self::complaints([$store->id])[$store->id] ?? 0;
        $paper = self::ending()[$store->id] ?? null;

        return array_values(array_filter([
            !$store->status ? $tip('bad', 'store_off', null) : null,
            $angry >= self::COMPLAINTS ? ['title' => trans_choice('admin.tip_store_angry', $angry, ['count' => $angry])] + $tip('warm', 'store_angry', null) : null,
            $paper ? $tip('warm', $paper['day']->isPast() ? 'paper_over' : 'paper_ends', 'papers', ['name' => StoreDocumentService::label($paper['type'], $store->module?->module_type)[app()->getLocale() === 'ar' ? 1 : 0], 'date' => self::day($paper['day'])]) : null,
            StoreHours::has($store) && !StoreSchedule::where('store_id', $store->id)->exists() ? $tip('warm', 'no_hours', 'hours') : null,
            !$sells ? $tip('warm', 'no_products', null) : null,
            !self::inZone($store) ? $tip('warm', 'out_of_zone', 'page') : null,
        ]));
    }

    /** Who signs in at the store besides the owner, as the owner's own team page has them. */
    public static function team(Store $store): Collection
    {
        return VendorEmployee::with('role')->where('store_id', $store->id)->orderBy('id')->get()->map(fn (VendorEmployee $one) => [
            'name' => trim("$one->f_name $one->l_name"), 'phone' => $one->phone, 'role' => $one->role?->name, 'status' => StoreTeamService::status($one),
        ]);
    }

    /** What Waddy's people wrote down about this store, the newest first. */
    public static function notes(Store $store): Collection
    {
        return StoreNote::where('store_id', $store->id)->orderByDesc('id')->limit(100)->get()->each(function (StoreNote $note) {
            $note->by = self::by($note->admin_id) ?? __('admin.note_by_gone');
            $note->mine = $note->isOf(auth('admin')->user());
        });
    }

    // -------------------------------------------------------------- on, off, gone

    /** Switches a store on or off for customers. Off also signs everybody of the store out. */
    public static function turn(Store $store, bool $on): void
    {
        $store->status = (int) $on;
        $store->save();
        $vendor = $store->vendor;
        if (!$on) {
            $vendor?->forceFill(['auth_token' => null])->save();
            VendorEmployee::where('store_id', $store->id)->update(['auth_token' => null]);
        }
        $notice = $on ? 'store_account_unblock' : 'store_account_block';
        if (Helpers::getNotificationStatusData('store', $notice, 'push_notification_status', $store->id)) {
            rescue(function () use ($store, $on) {
                $data = ['title' => translate($on ? 'Account_Activation' : 'messages.suspended'), 'description' => translate($on ? 'messages.your_account_has_been_activated' : 'messages.your_account_has_been_suspended'), 'order_id' => '', 'image' => '', 'type' => $on ? 'unblock' : 'block'];
                StorePushService::send($store, $data);
                DB::table('user_notifications')->insert(['data' => json_encode($data), 'vendor_id' => $store->vendor_id, 'created_at' => now(), 'updated_at' => now()]);
            });
        }
        $wants = Helpers::get_mail_status($on ? 'unsuspend_mail_status_store' : 'suspend_mail_status_store') == '1' && Helpers::getNotificationStatusData('store', $notice, 'mail_status', $store->id);
        self::mail($store, (bool) $wants, fn ($name) => new VendorStatus($on ? 'unsuspended' : 'suspended', $name));
    }

    /** Why a store cannot be deleted now, as a word of lang/admin.php. */
    public static function kept(Store $store): ?string
    {
        if (Order::withoutGlobalScopes()->where('store_id', $store->id)->whereIn('order_status', OrderBoard::RUNNING)->exists()) {
            return 'store_kept_orders';
        }
        $only = !self::others($store);
        $wallet = $only ? StoreWallet::where('vendor_id', $store->vendor_id)->first() : null;
        $waits = ($only && WithdrawRequest::withoutGlobalScopes()->where('vendor_id', $store->vendor_id)->where('approved', 0)->exists()) || DisbursementDetails::where('store_id', $store->id)->where('status', 'pending')->exists();

        return $waits || ($wallet && (round($wallet->collected_cash, 2) > 0 || round($wallet->total_earning - $wallet->total_withdrawn, 2) > 0)) ? 'store_kept_money' : null;
    }

    private static function others(Store $store): bool
    {
        return Store::withoutGlobalScopes()->where('vendor_id', $store->vendor_id)->where('id', '!=', $store->id)->exists();
    }

    /** Orders and money stay in the reports. The owner goes too, unless they have another store. */
    public static function remove(Store $store): void
    {
        $vendor = $store->vendor;
        $last = !self::others($store);
        $files = [['store/', $store->getRawOriginal('logo')], ['store/cover/', $store->getRawOriginal('cover_photo')]];
        foreach ($store->deliverymen as $rider) {
            $files[] = ['delivery-man/', $rider->getRawOriginal('image')];
            foreach (json_decode((string) $rider->getRawOriginal('identity_image'), true) ?: [] as $picture) {
                $files[] = ['delivery-man/', is_array($picture) ? $picture['img'] ?? null : $picture];
            }
        }
        if ($last) {
            $files[] = ['vendor/', $vendor?->getRawOriginal('image')];
        }
        DB::transaction(function () use ($store, $vendor, $last) {
            VendorEmployee::where('store_id', $store->id)->update(['auth_token' => null, 'status' => 0]);
            $store->deliverymen()->delete();
            $store->discount()->delete();
            $store->schedules()->delete();
            $store->storeConfig()->delete();
            $store->translations()->delete();
            StoreNote::where('store_id', $store->id)->delete();
            if ($last) {
                $vendor?->userinfo()->delete();
                $vendor?->delete();
            }
            $store->delete();
        });
        foreach ($files as [$folder, $file]) {
            if ($file) {
                rescue(fn () => Helpers::check_and_delete($folder, $file));
            }
        }
    }

    public static function by(?int $admin): ?string
    {
        $admin = $admin ? Admin::withoutGlobalScopes()->find($admin, ['f_name', 'l_name']) : null;

        return $admin ? trim("$admin->f_name $admin->l_name") : null;
    }
}
