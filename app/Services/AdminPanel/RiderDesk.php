<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Mail\DmSelfRegistration;
use App\Mail\DmSuspendMail;
use App\Models\DeliveryHistory;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\OrderOffer;
use App\Support\AppClock;
use App\Support\RiderToken;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Waddy's own riders in the admin (AD-6): the list, one rider's page, who wants to
 * join, blocking, and their money. A store's own riders belong to the store.
 */
class RiderDesk
{
    public const PER_PAGE = 30;
    public const SHOWS = ['all', 'on', 'off', 'blocked'];
    public const SORTS = ['new', 'orders', 'rating', 'cash', 'name'];
    public const PAPERS = ['nid', 'passport', 'driving_license'];

    /** Lines of a rider's money: what they earned, got, took from customers and handed over. */
    public const MOVES = ['earned', 'given', 'cash', 'handed'];

    /** Under this average of the last ratings, from this many, a rider stands out. */
    private const LOW = 3.5;
    private const ENOUGH = 5;

    /** Offers answered in 30 days before the share they took says anything. */
    private const OFFERS = 10;

    // ------------------------------------------------------------------ the list

    /** Riders of Waddy that this person may see. */
    public static function all(): Builder
    {
        return DeliveryMan::whereNull('delivery_men.store_id');
    }

    /** @param  array{show: string, zone: ?int, vehicle: ?int, typed: string}  $with */
    public static function filtered(array $with): Builder
    {
        return self::shown($with['show'])
            ->when($with['zone'], fn ($q, $zone) => $q->where('delivery_men.zone_id', $zone))
            ->when($with['vehicle'], fn ($q, $vehicle) => $q->where('delivery_men.vehicle_id', $vehicle))
            ->when($with['typed'] !== '', fn ($q) => self::named($q, $with['typed']));
    }

    private static function shown(string $show): Builder
    {
        $query = self::all()->where('delivery_men.application_status', 'approved');

        return match ($show) {
            'on' => $query->where('delivery_men.status', 1)->where('delivery_men.active', 1),
            'off' => $query->where('delivery_men.status', 1)->where('delivery_men.active', 0),
            'blocked' => $query->where('delivery_men.status', 0),
            default => $query,
        };
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return array_combine(self::SHOWS, array_map(fn ($show) => self::shown($show)->count(), self::SHOWS));
    }

    public static function named(Builder $query, string $typed): Builder
    {
        return People::named($query, $typed, 'delivery_men', ['identity_number']);
    }

    public static function sorted(Builder $query, string $sort): Builder
    {
        $query->select('delivery_men.*');
        match ($sort) {
            'orders' => $query->orderByDesc(Order::withoutGlobalScopes()->selectRaw('COUNT(*)')->whereColumn('orders.delivery_man_id', 'delivery_men.id')->where('order_status', 'delivered')->where('created_at', '>=', now()->subDays(30))->toBase()),
            // Grouped once and joined: these tables have no index by rider.
            'rating' => $query->leftJoinSub(DB::table('d_m_reviews')->selectRaw('delivery_man_id AS rider, AVG(rating) AS best')->groupBy('delivery_man_id'), 'by_rider', 'by_rider.rider', '=', 'delivery_men.id')->orderByDesc('best'),
            'cash' => $query->leftJoinSub(DB::table('delivery_man_wallets')->selectRaw('delivery_man_id AS rider, MAX(collected_cash) AS best')->groupBy('delivery_man_id'), 'by_rider', 'by_rider.rider', '=', 'delivery_men.id')->orderByDesc('best'),
            'name' => $query->orderBy('delivery_men.f_name')->orderBy('delivery_men.l_name'),
            default => null,
        };

        return $query->orderByDesc('delivery_men.id');
    }

    public static function page(array $with, string $sort): LengthAwarePaginator
    {
        $page = self::sorted(self::filtered($with), $sort)->paginate(self::PER_PAGE)->withQueryString();

        return $page->setCollection(self::rows($page->getCollection()));
    }

    /** @param  Collection<int, DeliveryMan>  $riders */
    public static function rows(Collection $riders): Collection
    {
        if ($riders->isEmpty()) {
            return collect();
        }
        $riders->load(['zone', 'vehicle', 'wallet']);
        $ids = $riders->pluck('id');
        $orders = fn () => DB::table('orders')->whereIn('delivery_man_id', $ids)->groupBy('delivery_man_id');
        $month = $orders()->where('order_status', 'delivered')->where('created_at', '>=', now()->subDays(30))->selectRaw('delivery_man_id, COUNT(*) AS many')->pluck('many', 'delivery_man_id');
        $now = $orders()->whereIn('order_status', OrderBoard::RUNNING)->selectRaw('delivery_man_id, COUNT(*) AS many')->pluck('many', 'delivery_man_id');
        $stars = DB::table('d_m_reviews')->whereIn('delivery_man_id', $ids)->groupBy('delivery_man_id')->selectRaw('delivery_man_id, AVG(rating) AS average, COUNT(*) AS many')->get()->keyBy('delivery_man_id');
        $limit = CashDesk::limit('rider');

        return $riders->map(fn (DeliveryMan $rider) => [
            'id' => $rider->id, 'name' => OrderBoard::name($rider), 'phone' => $rider->phone, 'photo' => self::photo($rider), 'zone' => $rider->zone?->display_name ?: $rider->zone?->name, 'vehicle' => $rider->vehicle?->type,
            'state' => self::state($rider), 'now' => (int) ($now[$rider->id] ?? 0), 'month' => (int) ($month[$rider->id] ?? 0), 'rating' => isset($stars[$rider->id]) ? [number_format((float) $stars[$rider->id]->average, 1), (int) $stars[$rider->id]->many] : null,
            'cash' => round((float) $rider->wallet?->collected_cash, 2), 'over' => self::over($rider, $limit), 'joined' => $rider->created_at,
        ]);
    }

    /** new, refused, blocked, on (shift) or off */
    public static function state(DeliveryMan $rider): string
    {
        return match (true) {
            $rider->application_status === 'pending' => 'new', $rider->application_status === 'denied' => 'refused',
            !$rider->status => 'blocked', default => $rider->active ? 'on' : 'off',
        };
    }

    /** Holds more cash than they may; what Waddy owes them counts against it. */
    private static function over(DeliveryMan $rider, ?float $limit): bool
    {
        $wallet = $rider->wallet;

        return $limit !== null && $wallet && $wallet->collected_cash - ($wallet->total_earning - $wallet->total_withdrawn - $wallet->pending_withdraw) > $limit;
    }

    public static function photo(DeliveryMan $rider): ?string
    {
        return in_array((string) $rider->getRawOriginal('image'), ['', 'def.png'], true) ? null : $rider->image_full_url;
    }

    // ------------------------------------------------------------------ one rider

    public static function find(int $id): DeliveryMan
    {
        return self::all()->findOrFail($id);
    }

    public static function ordersOf(DeliveryMan $rider): Builder
    {
        return Order::withoutGlobalScopes()->where('orders.delivery_man_id', $rider->id);
    }

    /** The numbers and lines on top of the page. */
    public static function overview(DeliveryMan $rider): array
    {
        $rider->load(['zone', 'vehicle', 'wallet']);
        $store = ['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations')];
        $today = AppClock::days(AppClock::now(), AppClock::now());
        $month = now()->subDays(30);
        $last = self::ordersOf($rider)->where('order_status', 'delivered')->whereNotNull('picked_up')->whereNotNull('delivered')->where('delivered', '>=', $month)->orderByDesc('id')->limit(200)->toBase()->get(['picked_up', 'delivered']);
        $minutes = $last->map(fn ($order) => Carbon::parse($order->picked_up)->diffInMinutes(Carbon::parse($order->delivered)))->filter(fn ($many) => $many <= 240);
        $stars = DB::table('d_m_reviews')->where('delivery_man_id', $rider->id)->selectRaw('AVG(rating) AS average, COUNT(*) AS many')->first();
        $offers = OrderOffer::where('delivery_man_id', $rider->id)->whereIn('status', ['accepted', 'declined', 'expired'])->where('offered_at', '>=', $month)->toBase()->selectRaw("COUNT(*) AS many, SUM(CASE WHEN status = 'accepted' THEN 1 ELSE 0 END) AS taken")->first();
        $at = DeliveryHistory::where('delivery_man_id', $rider->id)->orderByDesc('id')->first();
        $running = self::ordersOf($rider)->with($store)->whereIn('order_status', OrderBoard::RUNNING)->orderBy('id')->get();
        $numbers = [
            'today' => self::ordersOf($rider)->where('order_status', 'delivered')->whereBetween('delivered', $today)->count(), 'fees' => (float) self::fees($rider)->whereBetween('created_at', $today)->sum(DB::raw('original_delivery_charge + dm_tips')),
            'month' => self::ordersOf($rider)->where('order_status', 'delivered')->where('created_at', '>=', $month)->count(), 'minutes' => $minutes->isEmpty() ? null : (int) round($minutes->avg()),
            'rating' => $stars->many ? [round((float) $stars->average, 1), (int) $stars->many] : null, 'taken' => $offers->many >= self::OFFERS ? (int) round(100 * $offers->taken / $offers->many) : null, 'offers' => (int) $offers->many,
            'running' => $running, 'latest' => self::ordersOf($rider)->with($store)->whereNotIn('order_status', OrderBoard::RUNNING)->orderByDesc('id')->limit(5)->get(),
            'at' => $at && is_numeric($at->latitude) && (float) $at->latitude != 0.0 ? $at : null, 'cash' => round((float) $rider->wallet?->collected_cash, 2), 'limit' => $limit = CashDesk::limit('rider'), 'over' => self::over($rider, $limit),
        ];

        return $numbers + ['tips' => self::tips($rider, $numbers)];
    }

    /** What stands out, the most serious first. @return list<array{tone: string, title: string, about: string}> */
    private static function tips(DeliveryMan $rider, array $numbers): array
    {
        $tip = fn (string $tone, string $key, array $with = []) => ['tone' => $tone, 'title' => __("admin.rtip_$key", $with), 'about' => __("admin.rtip_{$key}_about", $with)];
        $recent = DB::table('d_m_reviews')->where('delivery_man_id', $rider->id)->orderByDesc('id')->limit(10)->pluck('rating');
        $state = self::state($rider);

        return array_values(array_filter([
            $state === 'blocked' ? $tip('bad', 'blocked') : null,
            $state !== 'on' && $numbers['running']->isNotEmpty() ? $tip('bad', 'away', ['orders' => $numbers['running']->map(fn ($order) => "#$order->id")->take(3)->implode('، ')]) : null,
            $numbers['over'] ? $tip('warm', 'cash', ['amount' => \App\Services\StoreOrderBoard::exact($numbers['cash']), 'limit' => \App\Services\StoreOrderBoard::money($numbers['limit'])]) : null,
            $recent->count() >= self::ENOUGH && $recent->avg() < self::LOW ? $tip('warm', 'rating', ['rating' => number_format($recent->avg(), 1), 'count' => $recent->count()]) : null,
            $numbers['taken'] !== null && $numbers['taken'] < 50 ? $tip('warm', 'offers', ['percent' => $numbers['taken'], 'count' => $numbers['offers']]) : null,
            !self::papers($rider) ? $tip('', 'papers') : null,
        ]));
    }

    /** Pictures of the ID. @return list<string> */
    public static function papers(DeliveryMan $rider): array
    {
        return array_values(array_filter((array) $rider->identity_image_full_url));
    }

    // --------------------------------------------------------------------- money

    private static function fees(DeliveryMan $rider): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_transactions')->where('delivery_man_id', $rider->id); // a refund does not take the delivery back
    }

    /** What the rider has with Waddy now, as on the payouts page. @return array{earned: float, got: float, waits: float, cash: float, free: float} */
    public static function held(DeliveryMan $rider): array
    {
        $wallet = $rider->wallet;
        $part = fn (string $column) => round((float) $wallet?->$column, 2);

        return ['earned' => $part('total_earning'), 'got' => $part('total_withdrawn'), 'waits' => $part('pending_withdraw'), 'cash' => $part('collected_cash'),
            'free' => round((float) $wallet?->total_earning - (float) $wallet?->total_withdrawn - (float) $wallet?->pending_withdraw - (float) $wallet?->collected_cash, 2)];
    }

    /** Each line has kind, order, amount, extra (tips), way, at. Earnings only for riders who are paid per order. */
    public static function moves(DeliveryMan $rider, ?string $kind = null): \Illuminate\Database\Query\Builder
    {
        $cash = fn (string $type) => DB::table('account_transactions')->where('from_type', 'deliveryman')->where('from_id', $rider->id)->where('type', $type);
        $lists = [
            'earned' => self::fees($rider)->when(!$rider->earning && !$rider->wallet?->total_earning, fn ($q) => $q->whereRaw('1 = 0'))->selectRaw("'earned' AS kind, id, order_id AS about, original_delivery_charge + dm_tips AS amount, dm_tips AS extra, NULL AS way, created_at AS at"),
            'given' => DB::table('provide_d_m_earnings')->where('delivery_man_id', $rider->id)->selectRaw("'given' AS kind, id, ref AS about, amount, 0 AS extra, method AS way, created_at AS at"),
            'cash' => $cash('cash_in')->selectRaw("'cash' AS kind, id, ref AS about, amount, 0 AS extra, NULL AS way, created_at AS at"),
            'handed' => $cash('collected')->selectRaw("'handed' AS kind, id, ref AS about, amount, 0 AS extra, method AS way, created_at AS at"),
        ];
        $lists = $kind ? [$lists[$kind]] : array_values($lists);
        $all = array_shift($lists);
        foreach ($lists as $list) {
            $all->unionAll($list);
        }

        return DB::query()->fromSub($all, 'moves')->orderByDesc('at')->orderByDesc('id');
    }

    // ---------------------------------------------------------------- joining

    public static function applications(string $show, string $typed = ''): Builder
    {
        return self::all()->with(['zone', 'vehicle'])->where('delivery_men.application_status', $show === 'refused' ? 'denied' : 'pending')
            ->when($typed !== '', fn ($q) => self::named($q, $typed))->orderBy('delivery_men.id', $show === 'refused' ? 'desc' : 'asc');
    }

    /** What to look at before saying yes. @return list<array{0: string, 1: string}> tone and words */
    public static function look(DeliveryMan $rider): array
    {
        $same = $rider->identity_number ? DeliveryMan::withoutGlobalScopes()->whereNull('store_id')->where('identity_number', $rider->identity_number)->where('id', '!=', $rider->id)->first() : null;
        $papers = count(self::papers($rider));

        return array_values(array_filter([
            $same ? ['bad', __($same->status || $same->application_status !== 'approved' ? 'admin.rlook_same' : 'admin.rlook_same_blocked', ['name' => OrderBoard::name($same)])] : null,
            $rider->identity_type === 'nid' && !preg_match('/^\d{14}$/', strtr((string) $rider->identity_number, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)))) ? ['warm', __('admin.rlook_number')] : null,
            $papers === 0 ? ['warm', __('admin.rlook_papers')] : null,
            !self::photo($rider) ? ['warm', __('admin.rlook_photo')] : null,
            !$rider->zone || !$rider->zone->status ? ['warm', __('admin.rlook_zone')] : null,
            !$rider->vehicle ? ['warm', __('admin.rlook_vehicle')] : null,
        ]));
    }

    /** False when somebody else decided already. A refused rider can still be let in. */
    public static function decide(DeliveryMan $rider, bool $yes): bool
    {
        $done = self::all()->whereKey($rider->id)->whereIn('application_status', $yes ? ['pending', 'denied'] : ['pending'])
            ->toBase()->update(['application_status' => $yes ? 'approved' : 'denied', 'status' => (int) $yes, 'updated_at' => now()]) > 0;
        if ($done) {
            [$setting, $notice] = $yes ? ['approve_mail_status_dm', 'deliveryman_registration_approval'] : ['deny_mail_status_dm', 'deliveryman_registration_deny'];
            self::mail($rider, $setting, $notice, fn () => new DmSelfRegistration($yes ? 'approved' : 'denied', OrderBoard::name($rider)));
        }

        return $done;
    }

    private static function mail(DeliveryMan $rider, string $setting, string $notice, \Closure $mail): void
    {
        rescue(function () use ($rider, $setting, $notice, $mail) {
            if ($rider->email && config('mail.status') && Helpers::get_mail_status($setting) == '1' && Helpers::getNotificationStatusData('deliveryman', $notice, 'mail_status')) {
                Mail::to($rider->email)->send($mail());
            }
        });
    }

    // ------------------------------------------------------------- block, unblock

    /** A blocked rider is signed out, off shift, and gets no orders. */
    public static function turn(DeliveryMan $rider, bool $on): void
    {
        $rider->forceFill(['status' => (int) $on] + ($on ? [] : ['active' => 0]))->save();
        if (!$on) {
            RiderToken::revoke($rider);
        }
        $notice = $on ? 'deliveryman_account_unblock' : 'deliveryman_account_block';
        rescue(function () use ($rider, $on, $notice) {
            if (!in_array((string) $rider->fcm_token, ['', '@'], true) && Helpers::getNotificationStatusData('deliveryman', $notice, 'push_notification_status')) {
                // The rider app does not tell its language, so both.
                $both = fn (string $key) => __($key, [], 'ar') . ' · ' . __($key, [], 'en');
                $data = ['title' => $both($on ? 'admin.cust_push_on' : 'admin.cust_push_off'), 'description' => $both($on ? 'admin.rd_push_on' : 'admin.cust_push_off_text'), 'order_id' => '', 'image' => '', 'type' => $on ? 'unblock' : 'block'];
                Helpers::send_push_notif_to_device($rider->fcm_token, $data);
                DB::table('user_notifications')->insert(['data' => json_encode($data), 'delivery_man_id' => $rider->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        self::mail($rider, $on ? 'unsuspend_mail_status_dm' : 'suspend_mail_status_dm', $notice, fn () => new DmSuspendMail($on ? 'unsuspend' : 'suspend', $rider->f_name));
    }

    // ----------------------------------------------------------------- add, save

    /**
     * A new rider is approved at once. With a new password the rider signs in again.
     *
     * @param  array{image: ?UploadedFile, papers: list<UploadedFile>}  $files
     */
    public static function save(DeliveryMan $rider, array $said, array $files): DeliveryMan
    {
        $new = !$rider->exists;
        $password = $said['password'] ?? null;
        $rider->forceFill(array_diff_key($said, ['password' => 1, 'pay' => 1]));
        if ($password) {
            $rider->password = bcrypt($password);
        }
        // Paid per order only where that is open; who has it already keeps it until Waddy changes it.
        if (isset($said['pay'])) {
            $rider->earning = $said['pay'] === 'order' && (config('order.dm_freelance_enabled') || $rider->getRawOriginal('earning')) ? 1 : 0;
        }
        if ($files['image']) {
            $rider->image = $new ? Helpers::upload('delivery-man/', 'png', $files['image']) : Helpers::update('delivery-man/', $rider->getRawOriginal('image'), 'png', $files['image']);
        } elseif ($new) {
            $rider->image = 'def.png';
        }
        $before = $new ? [] : (json_decode((string) $rider->getRawOriginal('identity_image'), true) ?: []);
        if ($files['papers']) {
            $rider->identity_image = json_encode(array_map(fn ($paper) => ['img' => Helpers::upload('delivery-man/', 'png', $paper), 'storage' => Helpers::getDisk()], $files['papers']));
        } elseif ($new) {
            $rider->identity_image = '[]';
        }
        if ($new) {
            $rider->forceFill(['type' => 'zone_wise', 'application_status' => 'approved', 'status' => 1, 'active' => 0]);
        }
        $rider->save();
        if ($files['papers']) {
            self::forget($before);
        }
        if (!$new) {
            if ($password) {
                RiderToken::revoke($rider);
            }
            // Their name in the support chat follows.
            $rider->userinfo?->forceFill(['f_name' => $rider->f_name, 'l_name' => $rider->l_name, 'email' => $rider->email, 'phone' => $rider->phone, 'image' => $rider->image])->save();
        }

        return $rider;
    }

    private static function forget(array $papers): void
    {
        foreach ($papers as $paper) {
            $name = is_array($paper) ? ($paper['img'] ?? '') : $paper;
            if (is_string($name) && $name !== '' && $name !== 'def.png') {
                Helpers::check_and_delete('delivery-man/', basename($name));
            }
        }
    }

    /** Only who never had an order or money can go: everything else is history somebody may ask about. */
    public static function removable(DeliveryMan $rider): bool
    {
        $wallet = $rider->wallet;

        return !self::ordersOf($rider)->exists() && !DB::table('provide_d_m_earnings')->where('delivery_man_id', $rider->id)->exists() && !DB::table('account_transactions')->where('from_type', 'deliveryman')->where('from_id', $rider->id)->exists()
            && (!$wallet || ($wallet->total_earning == 0 && $wallet->collected_cash == 0 && $wallet->pending_withdraw == 0));
    }

    public static function drop(DeliveryMan $rider): void
    {
        $files = [...(json_decode((string) $rider->getRawOriginal('identity_image'), true) ?: []), (string) $rider->getRawOriginal('image')];
        DB::transaction(function () use ($rider) {
            $rider->userinfo?->delete();
            $rider->wallet?->delete();
            $rider->delete();
        });
        self::forget($files);
    }
}
