<?php

use App\Models\AdminRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Ready roles beside the owner (AD-6). A role that already has the name stays as it is. */
return new class extends Migration
{
    private const ROLES = [
        'Operations' => ['العمليات', ['order', 'pos', 'store', 'deliveryman', 'customer_management', 'collect_cash']],
        'Support' => ['خدمة العملاء', ['order', 'customer_management']],
        'Catalogue' => ['المنتجات', ['item', 'category', 'unit', 'attribute', 'addon']],
        'Finance' => ['المالية', ['report', 'withdraw_list', 'disbursement', 'account', 'provide_dm_earning', 'collect_cash']],
        'Marketing' => ['التسويق', ['coupon', 'cashback', 'banner', 'campaign', 'advertisement', 'notification', 'spots']],
    ];

    public function up(): void
    {
        // Role 1 is the owner's. On an empty database it is not there yet, and none of these may take its number.
        if (!DB::table('admin_roles')->where('id', 1)->exists()) {
            return;
        }
        $names = DB::table('admin_roles')->pluck('name')->map(fn ($name) => mb_strtolower(trim($name)))->all();
        foreach (self::ROLES as $name => [$arabic, $rights]) {
            if (in_array(mb_strtolower($name), $names, true)) {
                continue;
            }
            $id = DB::table('admin_roles')->insertGetId(['name' => $name, 'modules' => json_encode($rights), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            foreach (['en' => $name, 'ar' => $arabic] as $locale => $value) {
                DB::table('translations')->insert(['translationable_type' => AdminRole::class, 'translationable_id' => $id, 'locale' => $locale, 'key' => 'name', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    /** People may already have these roles, so they stay. */
    public function down(): void
    {
    }
};
