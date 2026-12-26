<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Cart lines were saved as "Item" / "ItemCampaign" since April 2026. Checkout
 * only knows the full name, so it took a campaign product for the ordinary
 * product with the same id.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['Item', 'ItemCampaign'] as $name) {
            DB::table('carts')->where('item_type', $name)->update(['item_type' => "App\\Models\\$name"]);
        }
    }

    /** Both names are readable by older code, so there is nothing to put back. */
    public function down(): void
    {
    }
};
