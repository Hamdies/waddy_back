<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AD-5: a product file that Waddy uploaded for a store needs no approval and has no plan limit. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('item_imports', 'by_admin')) {
            Schema::table('item_imports', fn (Blueprint $table) => $table->unsignedBigInteger('by_admin')->nullable()->after('store_id'));
        }
    }

    public function down(): void
    {
        Schema::table('item_imports', fn (Blueprint $table) => $table->dropColumn('by_admin'));
    }
};
