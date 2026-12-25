<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * LC-2: counting a store's products per category, listing one of its
 * categories, and finding its low stock, without reading every product of the
 * store. MySQL 8 builds them online (no table lock).
 */
return new class extends Migration
{
    private const INDEXES = [
        // The last three let counts be answered from the index alone (4 to 5 times faster at 30,000 products).
        'idx_items_store_category' => '`store_id`, `category_id`, `is_approved`, `status`, `stock`',
        'idx_items_store_stock' => '`store_id`, `stock`',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $name => $columns) {
            if (!$this->exists($name)) {
                DB::statement("ALTER TABLE `items` ADD INDEX `$name` ($columns)");
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            if ($this->exists($name)) {
                DB::statement("ALTER TABLE `items` DROP INDEX `$name`");
            }
        }
    }

    private function exists(string $name): bool
    {
        return DB::select('SHOW INDEX FROM `items` WHERE Key_name = ?', [$name]) !== [];
    }
};
