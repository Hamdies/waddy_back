<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Item;
use App\Models\Store;
use App\Models\Zone;
use App\Scopes\StoreScope;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Support\AdminAccess;
use App\Support\StoreWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Pictures at the top of the customer app (AD-7), and those the stores show on their own page. */
class BannerDeskController extends Controller
{
    /** What a tap opens => how the banner says it. */
    public const OPENS = ['store' => 'store_wise', 'product' => 'item_wise', 'link' => 'default'];

    public function index(Request $request)
    {
        $said = fn (string $name) => is_string($request->query($name)) ? $request->query($name) : '';
        $with = ['show' => $said('show') === 'stores' ? 'stores' : 'waddy', 'kind' => in_array($said('kind'), ['food', 'grocery', 'pets'], true) ? $said('kind') : null, 'zone' => ctype_digit($said('zone')) ? (int) $said('zone') : null];
        $banners = self::shown($with['show'])->with(['translations', 'zone'])->when(Scope::ids($with['kind'] ?? ''), fn ($q, $ids) => $q->whereIn('module_id', $ids))
            ->when($with['zone'], fn ($q, $zone) => $q->where(fn ($any) => $any->where('zone_id', $zone)->orWhereNull('zone_id')))->latest('id')->paginate(24)->withQueryString();

        return view('admin-views.grow.banners', ['with' => $with, 'banners' => $banners, 'targets' => self::targets($banners->getCollection()), 'counts' => ['waddy' => self::shown('waddy')->count(), 'stores' => self::shown('stores')->count()],
            'zones' => Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name']), 'kinds' => StoreDesk::kinds(), 'mine' => Scope::adminZone(), 'add' => $request->boolean('add')]);
    }

    private static function shown(string $show): Builder
    {
        return Banner::withoutGlobalScope('translate')->where('created_by', $show === 'stores' ? 'store' : 'admin');
    }

    /** @return Collection<int, array{id: int, name: string, url: ?string, on: bool}> what each banner opens, by banner; one that is gone is missing */
    private static function targets(Collection $banners): Collection
    {
        $of = fn (string $type) => $banners->where('type', $type)->pluck('data');
        $stores = Store::whereIn('id', $of('store_wise'))->get()->keyBy('id');
        $items = Item::withoutGlobalScope(StoreScope::class)->with('store')->whereIn('id', $of('item_wise'))->get()->keyBy('id');

        [$seesStores, $seesItems] = [AdminAccess::can('admin.stores.show'), AdminAccess::can('admin.products.store.view')];

        return $banners->mapWithKeys(function (Banner $banner) use ($stores, $items, $seesStores, $seesItems) {
            $target = ['store_wise' => $stores, 'item_wise' => $items][$banner->type][$banner->data] ?? null;

            $url = $target instanceof Store ? ($seesStores ? route('admin.stores.show', $target->id) : null) : ($target && $seesItems ? route('admin.products.store.view', ['store' => $target->store_id, 'id' => $target->id]) : null);

            return [$banner->id => $target ? ['id' => $target->id, 'name' => $target->name, 'url' => $url, 'on' => $target->status && ($target instanceof Store || ($target->is_approved && $target->store?->status))] : null];
        })->filter();
    }

    public function save(Request $request, $banner = null): JsonResponse
    {
        $banner = $banner ? self::shown('waddy')->findOrFail($banner) : new Banner(['status' => 1, 'created_by' => 'admin']);
        $mine = Scope::adminZone();
        $validator = Validator::make($request->all(), [
            'image' => [$banner->exists ? 'nullable' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191', 'opens' => 'required|in:' . implode(',', array_keys(self::OPENS)),
            'store' => 'exclude_unless:opens,store|required|integer', 'product' => 'exclude_unless:opens,product|required|integer', 'link' => 'exclude_unless:opens,link|required|url:http,https|max:255',
            'module' => 'exclude_unless:opens,link|required|integer|in:' . StoreDesk::kinds()->pluck('id')->implode(','), 'zone' => ['exclude_unless:opens,link', $mine ? 'required' : 'nullable', 'integer', $mine ? "in:$mine" : 'exists:zones,id'], 'featured' => 'nullable|boolean',
        ], ['image.*' => __('panel.picture_wrong'), 'title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'store.*' => __('admin.word_store_missing'), 'product.*' => __('admin.banner_wrong_product'), 'link.*' => __('panel.link_wrong'), 'module.*' => __('admin.word_kind_missing'), 'zone.*' => __('admin.offer_wrong_zones')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        // Within this person's zone; a store or product says the zone and kind itself.
        $store = $said['opens'] === 'store' ? StoreDesk::joined()->find($said['store']) : null;
        $item = $said['opens'] === 'product' ? Item::withoutGlobalScope(StoreScope::class)->with('store')->where('is_approved', 1)->find($said['product']) : null;
        if ($said['opens'] !== 'link' && !$store && !$item?->store) {
            return self::wrong(__($said['opens'] === 'store' ? 'admin.word_store_missing' : 'admin.banner_wrong_product'), $said['opens']);
        }
        $from = $store ?? $item?->store;
        DB::transaction(function () use ($request, $banner, $said, $store, $item, $from) {
            $banner->fill(['type' => self::OPENS[$said['opens']], 'data' => $store->id ?? $item->id ?? 0, 'default_link' => $said['link'] ?? null, 'module_id' => $item->module_id ?? $from->module_id ?? $said['module'], 'zone_id' => $from->zone_id ?? $said['zone'] ?? null, 'featured' => (int) ($said['featured'] ?? 0)]);
            if ($request->hasFile('image')) {
                $banner->image = $banner->image ? Helpers::update('banner/', $banner->image, 'png', $request->file('image')) : Helpers::upload('banner/', 'png', $request->file('image'));
            }
            $banner->title = ($said['title_en'] ?? '') ?: $said['title_ar'];
            $banner->save();
            StoreWords::write($banner, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
        });

        return response()->json(['message' => __('panel.banner_saved'), ...($banner->wasRecentlyCreated ? ['to' => route('admin.grow.banners')] : [])]);
    }

    /** On or off: also for a picture a store put on its own page. */
    public function turn(Request $request, $banner): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        Banner::findOrFail($banner)->update(['status' => $on]);

        return response()->json(['message' => __($on ? 'panel.banner_on' : 'panel.banner_off')]);
    }

    public function drop($banner): JsonResponse
    {
        $banner = self::shown('waddy')->findOrFail($banner);
        Helpers::check_and_delete('banner/', $banner->image);
        $banner->translations()->delete();
        $banner->delete();

        return response()->json(['message' => __('panel.banner_deleted')]);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
