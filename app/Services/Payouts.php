<?php

namespace App\Services;

use App\Models\DeliveryManWallet;
use App\Models\DisbursementDetails;
use App\Models\ProvideDMEarning;
use App\Models\StoreWallet;
use App\Models\WithdrawRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Waddy's side of paying out: deciding a withdrawal a store asked for, and
 * marking automatic payouts (stores and riders). Each locks the wallet first,
 * so two clicks, or two people, cannot book the same money twice.
 * The store's side is StoreMoney.
 */
class Payouts
{
    public const DONE = 'done';
    public const DECIDED = 'decided';
    public const SHORT = 'short';
    public const MISSING = 'missing';

    /** Pays (1) or refuses (2) a withdrawal that is still waiting. Returns one of the words above. */
    public static function decide(int $requestId, int $to, ?string $note): string
    {
        $vendorId = WithdrawRequest::whereKey($requestId)->value('vendor_id');
        if (!$vendorId || !in_array($to, [1, 2], true)) {
            return self::MISSING;
        }

        return DB::transaction(function () use ($requestId, $vendorId, $to, $note) {
            $wallet = StoreWallet::where('vendor_id', $vendorId)->lockForUpdate()->first();
            $request = WithdrawRequest::whereKey($requestId)->lockForUpdate()->first();
            if (!$wallet || !$request) {
                return self::MISSING;
            }
            if ((int) $request->approved !== 0) {
                return self::DECIDED;
            }
            if ($to === 1 && self::over($wallet)) { // Refusing gives money back, so that always works.
                return self::SHORT;
            }
            $wallet->pending_withdraw -= $request->amount;
            if ($to === 1) {
                $wallet->total_withdrawn += $request->amount;
            }
            $wallet->save();
            $request->approved = $to;
            $request->transaction_note = $note;
            $request->save();

            return self::DONE;
        });
    }

    /**
     * Moves lines of an automatic payout to pending, completed or canceled: all of
     * them or, when one cannot move, none.
     *
     * @return array{0: string, 1: ?string} one of the words above, and whose line stopped it
     */
    public static function mark(iterable $ids, string $to): array
    {
        if (!in_array($to, ['pending', 'completed', 'canceled'], true)) {
            return [self::MISSING, null];
        }
        // Always in the same order, so two admins cannot wait for each other.
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->sort()->values();
        $stopped = null;
        try {
            DB::transaction(function () use ($ids, $to, &$stopped) {
                foreach ($ids as $id) {
                    $result = self::markOne($id, $to, $whose);
                    if ($result !== self::DONE) {
                        $stopped = [$result, $whose];
                        throw new \DomainException($result);
                    }
                }
            });
        } catch (\DomainException) {
            return $stopped;
        }

        return [self::DONE, null];
    }

    private static function markOne(int $id, string $to, ?string &$whose): string
    {
        $line = DisbursementDetails::find($id);
        $store = $line?->store;
        $rider = $line?->delivery_man;
        $whose = $store?->name ?? trim($rider?->f_name . ' ' . $rider?->l_name);
        $wallet = match (true) {
            (bool) $store => StoreWallet::where('vendor_id', $store->vendor_id)->lockForUpdate()->first(),
            (bool) $rider => DeliveryManWallet::where('delivery_man_id', $rider->id)->lockForUpdate()->first(),
            default => null,
        };
        if (!$wallet) {
            return self::MISSING;
        }
        $line = DisbursementDetails::lockForUpdate()->find($id);
        $from = $line->status;
        if ($from === $to) {
            return self::DONE; // A second click: nothing more to book.
        }
        if ($from === 'completed' && $to === 'canceled') {
            return self::DECIDED;
        }

        // A waiting line holds its amount back, a paid one has taken it, a canceled one gave it back.
        $columns = ['pending' => 'pending_withdraw', 'completed' => 'total_withdrawn'];
        if (isset($columns[$from])) {
            $wallet->{$columns[$from]} -= $line->disbursement_amount;
        }
        if (isset($columns[$to])) {
            $wallet->{$columns[$to]} += $line->disbursement_amount;
        }
        if ($to !== 'canceled' && self::over($wallet)) {
            return self::SHORT;
        }
        $wallet->save();
        $line->status = $to;
        $line->save();
        $store ? self::storeRecord($line, $store->vendor_id, $from, $to) : self::riderRecord($line, $from, $to);

        return self::DONE;
    }

    /** A paid line also stands in the store's list of withdrawals. */
    private static function storeRecord(DisbursementDetails $line, int $vendorId, string $from, string $to): void
    {
        if ($from === 'completed') {
            WithdrawRequest::where('transaction_note', (string) $line->id)->where('vendor_id', $vendorId)->where('type', 'disbursement')->delete();
        }
        if ($to === 'completed') {
            $paid = new WithdrawRequest();
            $paid->vendor_id = $vendorId;
            $paid->amount = $line->disbursement_amount;
            $paid->withdrawal_method_id = $line->payment_method;
            $paid->withdrawal_method_fields = $line->withdraw_method?->method_fields;
            $paid->approved = 1;
            $paid->transaction_note = $line->id;
            $paid->type = 'disbursement';
            $paid->save();
        }
    }

    /** And a rider's paid line in the list of earnings handed over. */
    private static function riderRecord(DisbursementDetails $line, string $from, string $to): void
    {
        if ($from === 'completed') {
            ProvideDMEarning::where('ref', (string) $line->id)->where('delivery_man_id', $line->delivery_man_id)->where('amount', $line->disbursement_amount)->first()?->delete();
        }
        if ($to === 'completed') {
            $paid = new ProvideDMEarning();
            $paid->delivery_man_id = $line->delivery_man_id;
            $paid->method = $line->withdraw_method?->method_name;
            $paid->ref = $line->id;
            $paid->amount = $line->disbursement_amount;
            $paid->save();
        }
    }

    /** Hands a rider earnings outside the automatic payouts. False when the balance is smaller. */
    public static function giveRider(int $riderId, float $amount, ?string $method, ?string $ref): bool
    {
        return DB::transaction(function () use ($riderId, $amount, $method, $ref) {
            $wallet = DeliveryManWallet::where('delivery_man_id', $riderId)->lockForUpdate()->first();
            if (!$wallet || round($wallet->total_earning - $wallet->total_withdrawn, 2) < round($amount, 2)) {
                return false;
            }
            $paid = new ProvideDMEarning();
            $paid->delivery_man_id = $riderId;
            $paid->method = $method;
            $paid->ref = $ref;
            $paid->amount = $amount;
            $paid->save();
            $wallet->total_withdrawn += $amount;
            $wallet->save();

            return true;
        });
    }

    private static function over(Model $wallet): bool
    {
        return round($wallet->total_earning, 2) < round($wallet->total_withdrawn + $wallet->pending_withdraw, 2);
    }
}
