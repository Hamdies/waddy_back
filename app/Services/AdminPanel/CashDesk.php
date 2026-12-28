<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Mail\CollectCashMail;
use App\Models\AccountTransaction;
use App\Models\DeliveryMan;
use App\Models\Store;
use App\Services\Payouts;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Cash that riders and stores took from customers and hold for Waddy (AD-4). */
class CashDesk
{
    public const PER_PAGE = 30;

    /** Who holds cash, the most first. "ref" is what Payouts::collect takes: the rider, or the store's vendor. */
    public static function holders(string $who, string $typed = ''): LengthAwarePaginator
    {
        $limit = self::limit($who);
        $page = self::holding($who)->when($typed !== '', fn ($q) => self::named($q, $who, $typed))
            ->addSelect(['w.collected_cash', DB::raw('w.total_earning - w.total_withdrawn - w.pending_withdraw AS earned')])->orderByDesc('w.collected_cash')->paginate(self::PER_PAGE)->withQueryString();
        $refs = $page->getCollection()->map(fn ($one) => $who === 'rider' ? $one->id : $one->vendor_id);
        $last = AccountTransaction::where('type', 'collected')->where('from_type', self::type($who))->whereIn('from_id', $refs)->groupBy('from_id')->selectRaw('from_id, MAX(created_at) AS at')->toBase()->pluck('at', 'from_id');

        return $page->through(function ($one) use ($who, $limit, $last) {
            $ref = $who === 'rider' ? $one->id : $one->vendor_id;

            return ['who' => $who, 'id' => $one->id, 'ref' => $ref, 'name' => $who === 'rider' ? OrderBoard::name($one) : $one->name, 'phone' => $one->phone, 'cash' => round((float) $one->collected_cash, 2),
                // What Waddy owes them counts against the cash, as in the rule that stops new cash orders.
                'over' => $limit !== null && $one->collected_cash - $one->earned > $limit, 'last' => $last[$ref] ?? null];
        });
    }

    /** @return array{count: int, sum: float} */
    public static function total(string $who): array
    {
        $row = self::holding($who)->toBase()->select(DB::raw('COUNT(DISTINCT w.id) AS many'), DB::raw('SUM(w.collected_cash) AS cash'))->first();

        return ['count' => (int) $row->many, 'sum' => round((float) $row->cash, 2)];
    }

    private static function holding(string $who): Builder
    {
        if ($who === 'rider') {
            return DeliveryMan::whereNull('delivery_men.store_id')->join('delivery_man_wallets AS w', 'w.delivery_man_id', '=', 'delivery_men.id')->where('w.collected_cash', '>', 0)
                ->select('delivery_men.id', 'f_name', 'l_name', 'phone');
        }

        // An owner with more stores has one wallet.
        return Store::join('store_wallets AS w', 'w.vendor_id', '=', 'stores.vendor_id')->where('w.collected_cash', '>', 0)
            ->whereRaw('stores.id = (SELECT MIN(s.id) FROM stores s WHERE s.vendor_id = stores.vendor_id)')->select('stores.id', 'stores.vendor_id', 'stores.name', 'stores.phone');
    }

    private static function named(Builder $query, string $who, string $typed): Builder
    {
        $like = '%' . addcslashes($typed, '%_\\') . '%';

        return $query->where(fn ($q) => $who === 'rider'
            ? $q->whereRaw("CONCAT(f_name, ' ', COALESCE(l_name, '')) LIKE ?", [$like])->orWhere('phone', 'like', $like)
            : $q->where('stores.name', 'like', $like)->orWhere('stores.phone', 'like', $like));
    }

    /** From how much cash they get no new cash orders; null when that rule is off. */
    public static function limit(string $who): ?float
    {
        [$on, $most] = $who === 'rider' ? ['cash_in_hand_overflow_delivery_man', 'dm_max_cash_in_hand'] : ['cash_in_hand_overflow_store', 'cash_in_hand_overflow_store_amount'];
        $set = DB::table('business_settings')->whereIn('key', [$on, $most])->pluck('value', 'key');

        return ($set[$on] ?? 0) && is_numeric($set[$most] ?? null) ? (float) $set[$most] : null;
    }

    public static function type(string $who): string
    {
        return $who === 'rider' ? 'deliveryman' : 'store';
    }

    /** What came in, the newest first. Of one zone when the person works for one. */
    public static function taken(string $who): Builder
    {
        return AccountTransaction::where('type', 'collected')->where('from_type', self::type($who))
            ->when(Scope::adminZone(), fn ($q) => $q->whereIn('from_id', $who === 'rider' ? DeliveryMan::withoutGlobalScope('storage')->select('delivery_men.id') : Store::withoutGlobalScope('translate')->select('stores.vendor_id')))
            ->latest()->latest('id');
    }

    /** Null when they do not hold that much, or are not this admin's. */
    public static function collect(string $who, int $ref, float $amount, string $method, ?string $note): ?AccountTransaction
    {
        $person = $who === 'rider' ? DeliveryMan::find($ref) : Store::where('vendor_id', $ref)->first();
        $taken = $person ? Payouts::collect(self::type($who), $ref, $amount, $method, $note) : null;
        if ($taken && $who === 'rider') {
            rescue(fn () => self::tell($person, $taken)); // The money is booked, whatever happens to the message.
        }

        return $taken;
    }

    private static function tell(DeliveryMan $rider, AccountTransaction $taken): void
    {
        $wants = fn (string $how) => Helpers::getNotificationStatusData('deliveryman', 'deliveryman_collect_cash', $how);
        if ($rider->fcm_token && $wants('push_notification_status')) {
            $data = ['title' => translate('messages.Cash_Collected'), 'description' => translate('messages.Your_hand_in_cash_has_been_collected_by_admin'), 'order_id' => '', 'image' => '', 'type' => 'cash_collect'];
            Helpers::send_push_notif_to_device($rider->fcm_token, $data);
            DB::table('user_notifications')->insert(['data' => json_encode($data), 'delivery_man_id' => $rider->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($rider->email && config('mail.status') && Helpers::get_mail_status('cash_collect_mail_status_dm') == '1' && $wants('mail_status')) {
            Mail::to($rider->email)->send(new CollectCashMail($taken, $rider->f_name));
        }
    }
}
