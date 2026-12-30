<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\DeliveryMan;
use App\Models\DeliveryManWallet;
use App\Models\Disbursement;
use App\Models\DisbursementDetails;
use App\Models\Store;
use App\Models\StoreWallet;
use App\Support\AppClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Makes the list of automatic payouts: what stores or riders have to get, when
 * it is more than the least amount and they gave their bank details. It is made on
 * the day and time of the settings; Waddy pays the list under Money, Payouts.
 */
class AutomaticPayouts
{
    /** What the settings call each side. */
    private const SIDES = ['store' => 'store', 'delivery_man' => 'dm'];

    /** Every minute (Kernel): makes the lists whose day and time have come, in Cairo time. */
    public static function run(): void
    {
        foreach (array_keys(self::SIDES) as $for) {
            self::makeDue($for);
        }
    }

    /** Once per day, and up to an hour late, for when the server was busy or being updated. */
    public static function makeDue(string $for): ?Disbursement
    {
        $side = self::SIDES[$for];
        $settings = DB::table('business_settings')->whereIn('key', ['disbursement_type', "{$side}_disbursement_time_period", "{$side}_disbursement_week_start", "{$side}_disbursement_create_time", "{$side}_disbursement_made_on"])->pluck('value', 'key');
        $now = AppClock::now();
        if (!self::isDue($now, $settings->all(), $side) || ($settings["{$side}_disbursement_made_on"] ?? null) === $now->toDateString()) {
            return null;
        }
        Helpers::businessUpdateOrInsert(['key' => "{$side}_disbursement_made_on"], ['value' => $now->toDateString()]);

        return self::make($for);
    }

    private static function isDue(Carbon $now, array $settings, string $side): bool
    {
        if (($settings['disbursement_type'] ?? null) !== 'automated') {
            return false;
        }
        $time = $settings["{$side}_disbursement_create_time"] ?? '';
        $late = $now->copy()->setTimeFromTimeString(preg_match('/^\d\d:\d\d/', (string) $time) ? substr($time, 0, 5) : '12:00')->diffInMinutes($now, false);

        return $late >= 0 && $late < 60 && match ($settings["{$side}_disbursement_time_period"] ?? 'daily') {
            'weekly' => strtolower($now->englishDayOfWeek) === ($settings["{$side}_disbursement_week_start"] ?? 'sunday'),
            'monthly' => $now->isLastOfMonth(),
            default => true,
        };
    }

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
