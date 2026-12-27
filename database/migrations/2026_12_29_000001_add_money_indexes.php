<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * RD-4: a store's Money pages, without reading every store's rows. MySQL 8
 * builds them online (no table lock).
 */
return new class extends Migration
{
    private const INDEXES = [
        'order_transactions' => ['idx_order_transactions_vendor' => '`vendor_id`, `created_at`'],
        'withdraw_requests' => ['idx_withdraw_requests_vendor' => '`vendor_id`, `created_at`'],
        'expenses' => ['idx_expenses_store' => '`store_id`, `created_at`'],
        'disbursement_details' => ['idx_disbursement_details_store' => '`store_id`, `created_at`'],
        'order_taxes' => ['idx_order_taxes_order' => '`order_id`'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                if (!$this->exists($table, $name)) {
                    DB::statement("ALTER TABLE `$table` ADD INDEX `$name` ($columns)");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            foreach (array_keys($indexes) as $name) {
                if ($this->exists($table, $name)) {
                    DB::statement("ALTER TABLE `$table` DROP INDEX `$name`");
                }
            }
        }
    }

    private function exists(string $table, string $name): bool
    {
        return DB::select("SHOW INDEX FROM `$table` WHERE Key_name = ?", [$name]) !== [];
    }
};
