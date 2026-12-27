<?php

namespace App\Services;

use App\Models\StoreWallet;
use App\Models\Vendor;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * What a store has with Waddy, and moving it: asking for a withdrawal, taking
 * the request back, and settling cash the store holds against its earnings.
 * Each one locks the wallet first, so two clicks cannot spend the same money.
 * The app and the dashboard both use this.
 */
class StoreMoney
{
    /** The id of the new request, or null when the balance is smaller than the amount. */
    public static function withdraw(int $vendorId, float $amount, int $methodId, array $fields): ?int
    {
        $amount = round($amount, 2);

        return DB::transaction(function () use ($vendorId, $amount, $methodId, $fields) {
            $wallet = self::locked($vendorId);
            if (!$wallet || $amount <= 0 || $amount > $wallet->balance) {
                return null;
            }
            $id = DB::table('withdraw_requests')->insertGetId([
                'vendor_id' => $vendorId,
                'amount' => $amount,
                'transaction_note' => null,
                'withdrawal_method_id' => $methodId,
                'withdrawal_method_fields' => json_encode($fields),
                'approved' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $wallet->increment('pending_withdraw', $amount);

            return $id;
        });
    }

    /** Takes back a request that is still waiting; a paid or refused one is part of the store's records (404). */
    public static function takeBack(int $vendorId, $requestId): void
    {
        DB::transaction(function () use ($vendorId, $requestId) {
            $wallet = self::locked($vendorId);
            $request = WithdrawRequest::where('vendor_id', $vendorId)->where('approved', 0)->lockForUpdate()->findOrFail($requestId);
            $wallet?->decrement('pending_withdraw', $request->amount);
            $request->delete();
        });
    }

    /** Pays the cash the store holds out of its earnings, as far as they reach. Returns the amount settled. */
    public static function settle(int $vendorId): float
    {
        return DB::transaction(function () use ($vendorId) {
            $wallet = self::locked($vendorId);
            $amount = $wallet ? self::canSettle($wallet) : 0.0;
            if ($amount <= 0) {
                return 0.0;
            }
            $all = $amount >= (float) $wallet->collected_cash;
            $wallet->total_withdrawn += $amount;
            $wallet->collected_cash = $all ? 0 : $wallet->collected_cash - $amount;
            $wallet->save();
            DB::table('withdraw_requests')->insert([
                'vendor_id' => $vendorId,
                'amount' => $amount,
                'transaction_note' => $all ? 'Store_wallet_adjustment_full' : 'Store_wallet_adjustment_partial',
                'withdrawal_method_id' => null,
                'withdrawal_method_fields' => null,
                'approved' => 1,
                'type' => 'adjustment',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $amount;
        });
    }

    /** Earned and not withdrawn or asked for, before the cash the store holds comes off. */
    private static function earnings(StoreWallet $wallet): float
    {
        return round($wallet->total_earning - ($wallet->total_withdrawn + $wallet->pending_withdraw), 8);
    }

    private static function canSettle(StoreWallet $wallet): float
    {
        return max(0.0, min((float) $wallet->collected_cash, self::earnings($wallet)));
    }

    private static function locked(int $vendorId): ?StoreWallet
    {
        return StoreWallet::where('vendor_id', $vendorId)->lockForUpdate()->first();
    }

    /** Waddy sends the balance by itself, so stores do not ask for it. Read fresh: an old copy would let a request through. */
    public static function isAutomatic(): bool
    {
        return DB::table('business_settings')->where('key', 'disbursement_type')->value('value') === 'automated';
    }

    /** What the Balance page shows. The rules for paying cash are the app's (VendorController::get_profile). */
    public static function state(Vendor $vendor): array
    {
        $wallet = StoreWallet::where('vendor_id', $vendor->id)->first() ?? new StoreWallet(['vendor_id' => $vendor->id]);
        $settings = DB::table('business_settings')->whereIn('key', ['min_amount_to_pay_store', 'digital_payment', 'store_disbursement_time_period',
            'store_disbursement_week_start', 'store_disbursement_min_amount', 'store_disbursement_waiting_time'])->pluck('value', 'key');
        $held = (float) $wallet->collected_cash;
        $online = json_decode($settings['digital_payment'] ?? '{}', true)['status'] ?? 0;
        $latest = WithdrawRequest::where('vendor_id', $vendor->id)->where('type', 'manual')->latest('id')->first();

        return [
            'balance' => (float) $wallet->balance,
            'available' => max(0.0, (float) $wallet->balance),
            'earned' => (float) $wallet->total_earning,
            'withdrawn' => (float) $wallet->total_withdrawn,
            'waiting' => (float) $wallet->pending_withdraw,
            'held' => $held,
            'settle' => self::canSettle($wallet),
            'pay' => $held > 0 && $online == 1 && $held > $wallet->balance && $held >= (float) ($settings['min_amount_to_pay_store'] ?? 0),
            'refused' => $latest && (int) $latest->approved === 2 ? $latest : null,
            'automatic' => self::isAutomatic() ? [
                'every' => in_array($settings['store_disbursement_time_period'] ?? '', ['weekly', 'monthly'], true) ? $settings['store_disbursement_time_period'] : 'daily',
                'day' => $settings['store_disbursement_week_start'] ?? 'sunday',
                'from' => (float) ($settings['store_disbursement_min_amount'] ?? 0),
                'days' => (int) ($settings['store_disbursement_waiting_time'] ?? 0),
            ] : null,
        ];
    }

    /**
     * Withdrawals, automatic payouts, settled cash and cash paid online in one
     * list. A finished payout also writes a withdraw request, left out here.
     */
    public static function history(Vendor $vendor, int $storeId, ?string $kind = null): LengthAwarePaginator
    {
        $rows = fn (string $table, string $kind, string $amount, string $state) => DB::table($table)->selectRaw("id, $kind AS kind, $amount AS amount, $state AS state, created_at, updated_at");
        $lists = [
            'withdrawal' => $rows('withdraw_requests', "'withdrawal'", 'amount', 'approved')->where('vendor_id', $vendor->id)->where('type', 'manual'),
            'payout' => $rows('disbursement_details', "'payout'", 'disbursement_amount', "CASE status WHEN 'completed' THEN 1 WHEN 'canceled' THEN 2 ELSE 0 END")->where('store_id', $storeId),
            'cash' => $rows('withdraw_requests', "'settled'", 'amount', 'approved')->where('vendor_id', $vendor->id)->where('type', 'adjustment')
                ->unionAll($rows('account_transactions', "'paid'", 'amount', '1')->where('type', 'collected')->where('created_by', 'store')->where('from_type', 'store')->where('from_id', $vendor->id)),
        ];
        $all = isset($lists[$kind]) ? $lists[$kind] : $lists['withdrawal']->unionAll($lists['payout'])->unionAll($lists['cash']);
        $page = DB::query()->fromSub($all, 'history')->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();

        $ids = fn (string $kind) => $page->getCollection()->where('kind', $kind)->pluck('id');
        $requests = WithdrawRequest::withoutGlobalScopes()->whereIn('id', $ids('withdrawal'))->get()->keyBy('id');
        $names = WithdrawalMethod::whereIn('id', $requests->pluck('withdrawal_method_id')->filter())->pluck('method_name', 'id');
        $payouts = DB::table('disbursement_details')->leftJoin('disbursement_withdrawal_methods AS m', 'm.id', '=', 'disbursement_details.payment_method')
            ->whereIn('disbursement_details.id', $ids('payout'))->get(['disbursement_details.id', 'disbursement_id', 'method_name', 'method_fields'])->keyBy('id');
        $paid = DB::table('account_transactions')->whereIn('id', $ids('paid'))->pluck('method', 'id');

        $page->getCollection()->transform(function ($row) use ($requests, $names, $payouts, $paid) {
            [$row->account, $row->fields, $row->note, $row->number] = match ($row->kind) {
                'withdrawal' => [$names[$requests[$row->id]?->withdrawal_method_id] ?? null, $requests[$row->id]?->withdrawal_method_fields, $requests[$row->id]?->transaction_note, $row->id],
                'payout' => [$payouts[$row->id]->method_name ?? null, $payouts[$row->id]->method_fields ?? null, null, $payouts[$row->id]->disbursement_id ?? null],
                'paid' => [$paid[$row->id] ?? null, null, null, $row->id],
                default => [null, null, null, $row->id],
            };
            $row->account = trim($row->account . ' ' . self::ending($row->fields));

            return $row;
        });

        return $page;
    }

    /** "•• 4821": enough to recognise an account by. Takes its longest number. */
    public static function ending($fields): string
    {
        $fields = is_string($fields) ? json_decode($fields, true) : $fields;
        $numbers = array_map(fn ($value) => preg_replace('/\D/', '', (string) $value), array_filter((array) $fields, 'is_scalar'));
        usort($numbers, fn ($a, $b) => strlen($b) <=> strlen($a));

        return strlen($numbers[0] ?? '') > 4 ? "\u{2066}•• " . substr($numbers[0], -4) . "\u{2069}" : '';
    }
}
