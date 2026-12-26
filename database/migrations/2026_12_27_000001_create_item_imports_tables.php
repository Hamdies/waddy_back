<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Product files a store uploads in the dashboard: one row per file, and one per line that could not be saved. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('action', 10); // import | update
            $table->string('original_name');
            $table->string('path');
            $table->string('status', 10)->default('queued'); // queued | running | done | failed
            $table->string('message', 100)->nullable();
            $table->unsignedInteger('total')->nullable();
            // Rows already dealt with: a run that stopped halfway goes on from here.
            $table->unsignedInteger('handled')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('unchanged')->default(0);
            $table->unsignedInteger('for_approval')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['store_id', 'id']);
            $table->index('status');
        });

        Schema::create('item_import_problems', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_import_id')->index();
            $table->unsignedInteger('line');
            $table->string('product')->nullable();
            $table->string('reason', 60);
            $table->string('value')->nullable();
        });

        // Looked up once per product when changes wait for approval; none of these had an index.
        foreach (self::ITEM_INDEXES as $table => $column) {
            if (Schema::hasTable($table) && !$this->hasIndex($table)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($column, "idx_{$table}_item"));
            }
        }
    }

    private const ITEM_INDEXES = ['temp_products' => 'item_id', 'taxables' => 'taxable_id', 'pharmacy_item_details' => 'item_id', 'ecommerce_item_details' => 'item_id',
        'item_tag' => 'item_id', 'item_nutrition' => 'item_id', 'allergy_item' => 'item_id', 'item_generic_names' => 'item_id'];

    private function hasIndex(string $table): bool
    {
        return DB::select("SHOW INDEX FROM `$table` WHERE Key_name = ?", ["idx_{$table}_item"]) !== [];
    }

    public function down(): void
    {
        foreach (array_keys(self::ITEM_INDEXES) as $table) {
            if (Schema::hasTable($table) && $this->hasIndex($table)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex("idx_{$table}_item"));
            }
        }
        Schema::dropIfExists('item_import_problems');
        Schema::dropIfExists('item_imports');
    }
};
