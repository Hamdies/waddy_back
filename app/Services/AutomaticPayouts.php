<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\DeliveryManWallet;
use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\Store;
use App\Models\StoreWallet;
use Illuminate\Support\Facades\DB;

/**
 * Makes the list of automatic payouts: what stores or riders have to get, when
 * it is more than the least amount and they gave their bank details. The
 * commands store:disbursement and dm:disbursement call it; Waddy pays the list
 * under Money, Payouts.
 */
class AutomaticPayouts
{
    /** @param  string  $for  "store" or "delivery_man" */
    public static function make(string $for): ?Disbursement
    {
        $rider = $for === 'delivery_man';
        $least = (float) BusinessSetting::where('key', $rider ? 'dm_disbursement_min_amount' : 'store_disbursement_min_amount')->value('value');
        $people = $rider ? DeliveryMan::where('type', 'zone_wise')->where('earning', 1) : Store::query();

        return DB::transaction(function () use ($rider, $for, $least, $people) {
            $list = null;
            $total = 0;
            foreach ($people->with('disbursement_method')->lazyById(200) as $one) {
                if (!$one->disbursement_method) {
                    continue;
                }
                // Locked, so a payout that is asked for at this moment is not counted twice. An owner with more stores has one wallet: the first store gets it.
                $wallet = ($rider ? DeliveryManWallet::where('delivery_man_id', $one->id) : StoreWallet::where('vendor_id', $one->vendor_id))->lockForUpdate()->first();
                $amount = $wallet ? round($wallet->total_earning - $wallet->total_withdrawn - $wallet->pending_withdraw - $wallet->collected_cash, 2) : 0;
                if ($amount <= 0 || $amount <= $least) {
                    continue;
                }
                $list ??= self::open($for);
                DisbursementDetails::insert(['disbursement_id' => $list->id, $rider ? 'delivery_man_id' : 'store_id' => $one->id, 'disbursement_amount' => $amount,
                    'payment_method' => $one->disbursement_method->id, 'created_at' => now(), 'updated_at' => now()]);
                $wallet->increment('pending_withdraw', $amount);
                $total += $amount;
            }
            $list?->forceFill(['total_amount' => round($total, 2)])->save();

            return $list;
        });
    }

    private static function open(string $for): Disbursement
    {
        $list = new Disbursement();
        $list->id = max(1000 + Disbursement::count(), (int) Disbursement::max('id')) + 1;
        $list->title = "Disbursement # $list->id";
        $list->created_for = $for;
        $list->total_amount = 0;
        $list->save();

        return $list;
    }
}
