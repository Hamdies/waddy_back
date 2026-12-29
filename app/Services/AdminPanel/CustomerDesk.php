<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\CustomerLogic;
use App\CentralLogics\Helpers;
use App\Mail\AddFundToWallet;
use App\Mail\UserStatus;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\Search\SearchQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Customers as Waddy works with them (AD-6): the list, one person's page, blocking,
 * and money for their wallet. People of one zone see the customers of that zone.
 */
class CustomerDesk
{
    public const PER_PAGE = 30;
    public const SHOWS = ['all', 'new', 'quiet', 'wallet', 'blocked'];
    public const SORTS = ['new', 'orders', 'spent', 'wallet', 'name'];

    /** After how many days without an order a customer counts as gone quiet. */
    public const QUIET = 60;

    /** From how many refunds asked for in a month a customer stands out. */
    public const REFUNDS = 3;

    // ------------------------------------------------------------------ the list

    /** @param  array{show: string, kind: ?string, zone: ?int, typed: string}  $with */
    public static function filtered(array $with): Builder
    {
        return self::shown(self::all(), $with['show'])
            ->when(Scope::ids($with['kind'] ?? ''), fn ($q, $ids) => $q->whereIn('users.id', self::orders()->whereIn('orders.module_id', $ids)->select('orders.user_id')))
            ->when($with['zone'], fn ($q, $zone) => $q->where('users.zone_id', $zone))
            ->when($with['typed'] !== '', fn ($q) => self::named($q, $with['typed']));
    }

    private static function all(): Builder
    {
        return User::query()->when(Scope::adminZone(), fn ($q, $zone) => $q->where('users.zone_id', $zone));
    }

    /** Orders of people with an account. A guest's number can be the same as a customer's. */
    private static function orders(): \Illuminate\Database\Query\Builder
    {
        return DB::table('orders')->where('orders.is_guest', 0)->whereNotNull('orders.user_id');
    }

    private static function shown(Builder $query, string $show): Builder
    {
        return match ($show) {
            'new' => $query->where('users.created_at', '>=', now()->subDays(30)),
            'quiet' => $query->whereIn('users.id', self::orders()->select('orders.user_id'))->whereNotIn('users.id', self::orders()->where('orders.created_at', '>=', now()->subDays(self::QUIET))->select('orders.user_id')),
            'wallet' => $query->where('users.wallet_balance', '>', 0),
            'blocked' => $query->where('users.status', 0),
            default => $query,
        };
    }

    /** @return array<string, int> how many each filter shows */
    public static function counts(): array
    {
        return array_combine(self::SHOWS, array_map(fn ($show) => self::shown(self::all(), $show)->count(), self::SHOWS));
    }

    /** By name, email, or phone as it is kept (+20) and as people type it (0…). */
    public static function named(Builder $query, string $typed): Builder
    {
        $latin = strtr($typed, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩'), range(0, 9)));
        if (preg_match('/^[\d\s+()\-]+$/', $latin) && strlen($digits = preg_replace('/\D/', '', $latin)) >= 4) {
            return $query->where('users.phone', 'like', SearchQuery::contains(preg_replace('/^(0020|20|0)/', '', $digits)));
        }

        return $query->where(function ($all) use ($typed) {
            foreach (SearchQuery::fromString($typed)->terms() as $word) {
                $like = SearchQuery::contains($word);
                $all->where(fn ($any) => $any->where('users.f_name', 'like', $like)->orWhere('users.l_name', 'like', $like)->orWhere('users.email', 'like', $like));
            }
        });
    }

    public static function sorted(Builder $query, string $sort): Builder
    {
        if (in_array($sort, ['orders', 'spent'], true)) {
            $query->leftJoinSub(self::sums(), 'sums', 'sums.user_id', '=', 'users.id')->select('users.*')->orderByDesc("sums.$sort");
        }

        $query = match ($sort) {
            'name' => $query->orderBy('users.f_name')->orderBy('users.l_name'), 'wallet' => $query->orderByDesc('users.wallet_balance'), default => $query,
        };

        return $query->orderByDesc('users.id');
    }

    /** What each customer ordered: how many, what was delivered, and the last day. */
    private static function sums(?iterable $users = null): \Illuminate\Database\Query\Builder
    {
        return self::orders()->when($users !== null, fn ($q) => $q->whereIn('orders.user_id', $users))->groupBy('orders.user_id')
            ->selectRaw("orders.user_id, COUNT(*) AS orders, SUM(CASE WHEN order_status = 'delivered' THEN order_amount ELSE 0 END) AS spent, MAX(orders.created_at) AS last");
    }

    /** Orders, money and last day of these customers. @param  Collection<int, User>  $users */
    public static function told(Collection $users): Collection
    {
        return $users->isEmpty() ? collect() : self::sums($users->pluck('id'))->get()->keyBy('user_id');
    }

    public static function page(array $with, string $sort): LengthAwarePaginator
    {
        $page = self::sorted(self::filtered($with), $sort)->paginate(self::PER_PAGE)->withQueryString();
        $told = self::told($page->getCollection());
        $zones = DB::table('zones')->whereIn('id', $page->pluck('zone_id')->filter()->unique())->get(['id', 'name'])->pluck('name', 'id');

        return $page->through(fn (User $user) => self::row($user, $told[$user->id] ?? null) + ['zone' => $zones[$user->zone_id] ?? null]);
    }

    public static function row(User $user, ?object $told): array
    {
        return ['id' => $user->id, 'name' => OrderBoard::name($user), 'phone' => $user->phone, 'email' => $user->email, 'photo' => self::photo($user), 'orders' => (int) $told?->orders, 'spent' => (float) $told?->spent, 'last' => $told?->last,
            'wallet' => (float) $user->wallet_balance, 'on' => (bool) $user->status, 'joined' => $user->created_at];
    }

    public static function photo(User $user): ?string
    {
        return in_array((string) $user->getRawOriginal('image'), ['', 'def.png'], true) ? null : $user->image_full_url;
    }

    // --------------------------------------------------------------- one customer

    /** Somebody of one zone also opens who ordered there and last ordered elsewhere. */
    public static function find(int $id): User
    {
        $zone = Scope::adminZone();

        return User::when($zone, fn ($q) => $q->where(fn ($any) => $any->where('users.zone_id', $zone)->orWhereIn('users.id', self::orders()->where('orders.zone_id', $zone)->select('orders.user_id'))))->findOrFail($id);
    }

    /** This customer's orders, for people of one zone those of that zone. */
    public static function ordersOf(User $user): Builder
    {
        return Order::withoutGlobalScopes()->where('orders.user_id', $user->id)->where('orders.is_guest', 0)->when(Scope::adminZone(), fn ($q, $zone) => $q->where('orders.zone_id', $zone));
    }

    /** The numbers and lines on top of the page. */
    public static function overview(User $user): array
    {
        $sum = self::ordersOf($user)->toBase()->selectRaw("COUNT(*) AS many, SUM(order_status = 'delivered') AS done, SUM(order_status = 'canceled') AS gone, SUM(CASE WHEN order_status = 'delivered' THEN order_amount ELSE 0 END) AS spent, MAX(created_at) AS last")->first();
        $running = self::ordersOf($user)->whereIn('order_status', OrderBoard::RUNNING)->count();

        return [
            'orders' => (int) $sum->many, 'delivered' => (int) $sum->done, 'canceled' => (int) $sum->gone, 'spent' => (float) $sum->spent, 'last' => $sum->last, 'running' => $running,
            'latest' => self::ordersOf($user)->with(['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations')])->orderByDesc('id')->limit(5)->get(),
            'refunds' => Refund::whereIn('order_id', self::ordersOf($user)->select('orders.id'))->orderByDesc('id')->limit(5)->get(),
            'addresses' => CustomerAddress::withoutGlobalScopes()->where('user_id', $user->id)->orderByDesc('id')->limit(10)->get(),
            'by' => $user->ref_by ? User::find($user->ref_by) : null, 'brought' => User::where('ref_by', $user->id)->count(),
            'tips' => self::tips($user, $sum->last),
        ];
    }

    /** What stands out. @return list<array{tone: string, title: string, about: string}> */
    private static function tips(User $user, ?string $last): array
    {
        $tip = fn (string $tone, string $key, array $with = []) => ['tone' => $tone, 'title' => __("admin.ctip_$key", $with), 'about' => __("admin.ctip_{$key}_about", $with)];
        $asked = Refund::where('created_at', '>=', now()->subDays(30))->whereIn('order_id', self::ordersOf($user)->select('orders.id'))->count();
        $quiet = $last && \Illuminate\Support\Carbon::parse($last)->lt(now()->subDays(self::QUIET));

        return array_values(array_filter([
            !$user->status ? $tip('bad', 'blocked') : null,
            $asked >= self::REFUNDS ? ['title' => trans_choice('admin.ctip_refunds', $asked, ['count' => $asked])] + $tip('warm', 'refunds') : null,
            $quiet && $user->status ? $tip('', $user->wallet_balance > 0 ? 'quiet_money' : 'quiet', ['date' => StoreDesk::day($last), 'amount' => \App\Services\StoreOrderBoard::exact($user->wallet_balance)]) : null,
        ]));
    }

    // ------------------------------------------------------------- block, unblock

    /** A blocked customer is signed out of the app and cannot sign in. */
    public static function turn(User $user, bool $on): void
    {
        DB::transaction(function () use ($user, $on) {
            $user->forceFill(['status' => (int) $on])->save();
            if (!$on) {
                $user->tokens()->delete();
            }
        });
        $notice = $on ? 'customer_account_unblock' : 'customer_account_block';
        $wants = fn (string $how) => Helpers::getNotificationStatusData('customer', $notice, $how);
        rescue(function () use ($user, $on, $wants) {
            if (!$user->cm_firebase_token || !$wants('push_notification_status')) {
                return;
            }
            $language = $user->current_language_key === 'ar' ? 'ar' : 'en';
            $data = ['title' => __($on ? 'admin.cust_push_on' : 'admin.cust_push_off', [], $language), 'description' => __($on ? 'admin.cust_push_on_text' : 'admin.cust_push_off_text', [], $language), 'order_id' => '', 'image' => '', 'type' => $on ? 'unblock' : 'block'];
            Helpers::send_push_notif_to_device($user->cm_firebase_token, $data);
            DB::table('user_notifications')->insert(['data' => json_encode($data), 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        });
        rescue(function () use ($user, $on, $wants) {
            if ($user->email && config('mail.status') && Helpers::get_mail_status($on ? 'unsuspend_mail_status_user' : 'suspend_mail_status_user') == '1' && $wants('mail_status')) {
                Mail::to($user->email)->send(new UserStatus($on ? 'unsuspended' : 'suspended', OrderBoard::name($user)));
            }
        });
    }

    /** Name, phone and email; the name in their support chat follows. */
    public static function save(User $user, array $said): void
    {
        DB::transaction(function () use ($user, $said) {
            $user->forceFill($said);
            if ($user->isDirty('email')) {
                $user->is_email_verified = 0;
            }
            $user->save();
            $user->userinfo?->forceFill($said)->save();
        });
    }

    // --------------------------------------------------------------------- wallet

    public static function walletsOn(): bool
    {
        return (int) DB::table('business_settings')->where('key', 'wallet_status')->value('value') === 1;
    }

    /** Puts money in, with who did it and why. Null when it could not be booked. */
    public static function give(User $user, float $amount, string $why): ?WalletTransaction
    {
        $booked = DB::transaction(function () use ($user, $amount, $why) {
            $booked = CustomerLogic::create_wallet_transaction($user->id, $amount, 'add_fund_by_admin', $why);
            if ($booked instanceof WalletTransaction) {
                $booked->forceFill(['admin_id' => auth('admin')->id()])->save();

                return $booked;
            }

            return null;
        });
        if ($booked) { // It is booked, whatever happens to the message.
            rescue(fn () => Helpers::add_fund_push_notification($user->id));
            rescue(function () use ($user, $booked) {
                if ($user->email && config('mail.status') && Helpers::get_mail_status('add_fund_mail_status_user') == '1' && Helpers::getNotificationStatusData('customer', 'customer_add_fund_to_wallet', 'mail_status')) {
                    Mail::to($user->email)->send(new AddFundToWallet($booked));
                }
            });
        }

        return $booked;
    }
}
