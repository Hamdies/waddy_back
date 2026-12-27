<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RD-6: the app's permissions now cover the dashboard's pages too ("Payouts"
 * also opens payout accounts, and so on). Roles made in the app get the pages
 * of the permissions they already have. A role whose pages were chosen one by
 * one in the dashboard is left exactly as it is.
 */
return new class extends Migration
{
    /** What each permission stood for before. */
    private const OLD = [
        'orders' => ['order', 'pos', 'chat'],
        'prep' => ['prep'],
        'menu' => ['item', 'addon'],
        'reviews' => ['reviews'],
        'reports' => ['report'],
        'payouts' => ['wallet', 'my_wallet', 'bank_info'],
        'admin' => ['store_setup', 'my_shop', 'employee', 'custom_role', 'campaign', 'coupon', 'banner'],
    ];

    private const ADDED = [
        'menu' => ['category'],
        'reports' => ['dashboard', 'expense_report', 'vat_report'],
        'payouts' => ['wallet_method', 'disbursement_report'],
        'admin' => ['role', 'advertisement', 'advertisement_list', 'notification_setup', 'business_plan', 'deliveryman', 'deliveryman_list'],
    ];

    public function up(): void
    {
        foreach (DB::table('employee_roles')->whereNotNull('store_id')->get(['id', 'modules']) as $role) {
            $modules = array_values(array_filter((array) json_decode($role->modules ?? '[]', true), 'is_string'));
            $perms = array_filter(self::OLD, fn ($keys) => in_array($keys[0], $modules, true));
            $exact = array_merge([], ...array_values($perms));
            sort($exact);
            $now = array_unique($modules);
            sort($now);
            if (!$perms || $exact !== $now) {
                continue;
            }
            $added = array_merge(['profile'], ...array_values(array_intersect_key(self::ADDED, $perms)));
            DB::table('employee_roles')->where('id', $role->id)->update(['modules' => json_encode([...$modules, ...$added])]);
        }
    }

    public function down(): void
    {
        // The added pages stay: which of them a store has chosen since cannot be told apart.
    }
};
