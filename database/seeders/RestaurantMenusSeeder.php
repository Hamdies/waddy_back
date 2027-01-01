<?php

namespace Database\Seeders;

use App\CentralLogics\StoreLogic;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\Item;
use App\Models\Module;
use App\Models\Store;
use App\Models\StoreSchedule;
use App\Models\Translation;
use App\Models\Vendor;
use App\Services\AdminPanel\StoreDesk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Restaurants with their whole menu, one file each in database/seeders/restaurants.
 *
 * Only adds what is missing: a store, section or item that exists is left as it
 * is, so pictures, prices and phone numbers changed in the admin survive a re-run.
 *
 * A new store starts switched off (status 0), so no customer sees it before it
 * has its pictures and its real phone number. Switch it on in the admin.
 *
 *   php artisan db:seed --class=RestaurantMenusSeeder --force
 */
class RestaurantMenusSeeder extends Seeder
{
    public function run(): void
    {
        $moduleId = Module::where('module_type', 'food')->value('id');
        if (!$moduleId) {
            $this->command->error('No food module found.');

            return;
        }

        foreach (glob(__DIR__ . '/restaurants/*.php') as $file) {
            $data = require $file;
            DB::transaction(fn () => $this->restaurant($data, $moduleId));
        }
    }

    private function restaurant(array $data, int $moduleId): void
    {
        $store = Store::withoutGlobalScopes()->where('module_id', $moduleId)->where('slug', $data['slug'])->first()
            ?? $this->createStore($data, $moduleId);
        if (!$store) {
            return;
        }

        $sections = [];
        $priority = count($data['sections']);
        foreach ($data['sections'] as $key => $section) {
            $sections[$key] = $this->section($store, $section, $priority--);
        }

        $added = 0;
        foreach ($data['items'] as $item) {
            $added += $this->item($store, $item, $sections[$item['section']]) ? 1 : 0;
        }

        $this->command->info("{$data['name']}: store #{$store->id}, {$added} item(s) added, " . (count($data['items']) - $added) . ' already there.');
    }

    private function createStore(array $data, int $moduleId): ?Store
    {
        $zone = StoreDesk::zoneAt($data['lat'], $data['lng']);
        if (!$zone) {
            $this->command->error("{$data['name']} is outside every active zone, skipped.");

            return null;
        }

        $vendor = new Vendor();
        $vendor->forceFill([
            'f_name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            // Nobody signs in with this; the owner gets a password from the admin.
            'password' => Hash::make(Str::random(32)),
            'status' => 1,
        ])->save();

        $store = new Store();
        $store->forceFill([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'],
            'address' => $data['address'],
            'latitude' => (string) $data['lat'],
            'longitude' => (string) $data['lng'],
            'vendor_id' => $vendor->id,
            'module_id' => $moduleId,
            'zone_id' => $zone->id,
            'minimum_order' => $data['minimum_order'],
            'delivery_time' => $data['delivery_time'],
            'store_business_model' => 'commission',
            'status' => 0,
        ])->save();
        // Set apart from the save above: the model makes its own slug when creating.
        DB::table('stores')->where('id', $store->id)->update(['slug' => $data['slug']]);

        $this->arabic(Store::class, $store->id, 'name', $data['name_ar']);
        $this->arabic(Store::class, $store->id, 'address', $data['address_ar']);

        if (!StoreSchedule::where('store_id', $store->id)->exists()) {
            StoreLogic::insert_schedule($store->id);
        }

        $store->cuisines()->sync(
            Cuisine::withoutGlobalScope('translate')->whereIn('name', $data['cuisines'])->forModule($moduleId)->pluck('id')->all(),
        );

        return $store;
    }

    /**
     * A shared category when the section names one that exists, so its items also
     * show when customers browse "Burgers"; otherwise a section of the store's own.
     */
    private function section(Store $store, array $section, int $priority): int
    {
        $find = fn (?int $owner) => Category::withoutGlobalScope('translate')
            ->where(['module_id' => $store->module_id, 'parent_id' => 0, 'name' => $section['name'], 'store_id' => $owner])
            ->value('id');

        if (($section['shared'] ?? false) && $id = $find(null)) {
            return $id;
        }
        if ($id = $find($store->id)) {
            return $id;
        }

        $category = new Category();
        $category->forceFill([
            'name' => $section['name'],
            'module_id' => $store->module_id,
            'store_id' => $store->id,
            'parent_id' => 0,
            'position' => 0,
            'priority' => $priority,
            'status' => 1,
        ])->save();
        $this->arabic(Category::class, $category->id, 'name', $section['name_ar']);

        return $category->id;
    }

    private function item(Store $store, array $data, int $categoryId): bool
    {
        if (Item::withoutGlobalScopes()->where('store_id', $store->id)->where('name', $data['name'])->exists()) {
            return false;
        }

        $item = new Item();
        $item->forceFill([
            'name' => $data['name'],
            'description' => $data['about'],
            'category_id' => $categoryId,
            'category_ids' => json_encode([['id' => (string) $categoryId, 'position' => 1]]),
            'price' => $data['price'],
            'discount' => 0,
            'discount_type' => 'percent',
            'module_id' => $store->module_id,
            'store_id' => $store->id,
            'veg' => $data['veg'] ?? 0,
            'status' => 1,
            'is_approved' => 1,
            'variations' => json_encode([]),
            'food_variations' => json_encode($data['choices'] ?? []),
            'add_ons' => json_encode([]),
            'attributes' => json_encode([]),
            'choice_options' => json_encode([]),
            'images' => [], // cast to array on the model, which encodes it
        ])->save();

        $this->arabic(Item::class, $item->id, 'name', $data['name_ar']);
        $this->arabic(Item::class, $item->id, 'description', $data['about_ar']);

        return true;
    }

    private function arabic(string $type, int $id, string $key, string $value): void
    {
        Translation::updateOrCreate(
            ['translationable_type' => $type, 'translationable_id' => $id, 'locale' => 'ar', 'key' => $key],
            ['value' => $value],
        );
    }
}
