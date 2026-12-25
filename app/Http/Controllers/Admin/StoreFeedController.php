<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessStoreFeedFile;
use App\Models\CatalogProduct;
use App\Models\Store;
use App\Models\StoreFeed;
use App\Models\StoreFeedFile;
use App\Models\StoreFeedProduct;
use App\Services\StoreFeedReader;
use App\Services\StoreFeedService;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Grocers' price and stock files: rules, uploads, reports and products to match. */
class StoreFeedController extends Controller
{
    public function index()
    {
        $feeds = $this->feeds()->with('store:id,name')
            ->withCount(['products as review_count' => fn ($q) => $q->forReview()])
            ->orderBy('id')->get();
        $lastFiles = StoreFeedFile::whereIn('id', StoreFeedFile::selectRaw('MAX(id)')->whereIn('store_feed_id', $feeds->pluck('id'))->groupBy('store_feed_id'))
            ->get(['id', 'store_feed_id', 'status', 'created_at'])->keyBy('store_feed_id');
        $stores = Store::withoutGlobalScope('translate')
            ->where('module_id', Config::get('module.current_module_id'))
            ->whereNotIn('id', $feeds->pluck('store_id'))
            ->orderBy('name')->get(['id', 'name']);

        return view('admin-views.store-feed.index', compact('feeds', 'lastFiles', 'stores'));
    }

    public function store(Request $request)
    {
        $request->validate(['store_id' => 'required|integer|unique:store_feeds,store_id']);
        abort_unless((bool) config('module.' . Config::get('module.current_module_type') . '.stock'), 422);
        $store = Store::withoutGlobalScope('translate')->where('module_id', Config::get('module.current_module_id'))->findOrFail((int) $request->input('store_id'));

        return to_route('admin.item.feeds.show', StoreFeed::create(['store_id' => $store->id])->id);
    }

    public function show(int $id)
    {
        $feed = $this->find($id);
        $files = $feed->files()->latest('id')->select(['id', 'original_name', 'status', 'message', 'counts', 'snapshot_at', 'created_at'])->limit(20)->get();
        $products = $feed->products()->forReview()->orderBy('name')->paginate(15);

        $taken = $feed->products()->whereNotNull('item_id')->pluck('item_id');
        $items = DB::table('items')->where('store_id', $feed->store_id)->whereNotIn('id', $taken)->get(['id', 'name']);
        $listed = DB::table('items')->where('store_id', $feed->store_id)->whereNotNull('catalog_product_id')->pluck('catalog_product_id');
        $catalog = DB::table('catalog_products')->where('module_id', $feed->store->module_id)->where('status', true)
            ->whereNotNull('image')->whereNotIn('id', $listed)->get(['id', 'name']);
        foreach ($products as $product) {
            $product->item_suggestions = StoreFeedService::suggestions((string) $product->name, $items);
            $product->catalog_suggestions = StoreFeedService::suggestions((string) $product->name, $catalog);
        }

        return view('admin-views.store-feed.show', compact('feed', 'files', 'products'));
    }

    public function update(Request $request, int $id)
    {
        $feed = $this->find($id);
        $data = $request->validate([
            'mode' => ['required', Rule::in(StoreFeed::MODES)],
            'external_store_no' => 'nullable|string|max:50',
            'stock_type' => ['required', Rule::in(StoreFeed::STOCK_TYPES)],
            'yes_stock' => 'required|integer|min:1|max:1000',
            'stock_buffer' => 'required|integer|min:0|max:100',
            'till_timing' => ['required', Rule::in(StoreFeed::TILL_TIMINGS)],
            'max_price_change' => 'required|integer|min:1|max:1000',
        ]);
        $data['is_full_list'] = $request->boolean('is_full_list');

        if ($data['mode'] === 'live' && $feed->mode !== 'live' && !$feed->files()->whereIn('status', ['tested', 'applied'])->exists()) {
            Toastr::error(translate('messages.feed_test_first'));

            return back()->withInput();
        }
        $feed->update($data);
        Toastr::success(translate('messages.feed_saved'));

        return back();
    }

    public function upload(Request $request, int $id)
    {
        $feed = $this->find($id);
        $request->validate(['file' => 'required|file|max:20480']);
        $upload = $request->file('file');
        $name = mb_substr($upload->getClientOriginalName(), 0, 250);
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['xlsx', 'csv'], true)) {
            Toastr::error(translate('messages.feed_wrong_type'));

            return back();
        }

        $file = $feed->files()->create([
            'source' => 'upload',
            'original_name' => $name,
            'path' => $upload->store("store-feeds/{$feed->id}", 'local'),
            'sha256' => hash_file('sha256', $upload->getRealPath()),
            'snapshot_at' => StoreFeedReader::snapshotTime($name, now()),
        ]);
        ProcessStoreFeedFile::dispatch($file->id);

        return to_route('admin.item.feeds.file', [$feed->id, $file->id]);
    }

    public function file(int $id, int $fileId)
    {
        $feed = $this->find($id);
        $file = $feed->files()->findOrFail($fileId);
        $isLatest = $file->id === (int) $feed->files()->max('id');

        return view('admin-views.store-feed.file', compact('feed', 'file', 'isLatest'));
    }

    /** Read the newest file again; with "force", apply what was held. */
    public function rerun(Request $request, int $id, int $fileId)
    {
        $feed = $this->find($id);
        $file = $feed->files()->findOrFail($fileId);
        // An older file would put old prices back.
        abort_unless($file->id === (int) $feed->files()->max('id') && $file->status !== 'queued', 422);

        $file->update(['status' => 'queued', 'message' => null]);
        ProcessStoreFeedFile::dispatch($file->id, $request->boolean('force'));

        return back();
    }

    /** Says what a barcode is: "item:12", "catalog:34", or "ignore". */
    public function match(Request $request, int $id, int $productId)
    {
        $feed = $this->find($id);
        $product = $feed->products()->forReview()->findOrFail($productId);
        $choice = $request->filled('item_id') ? 'item:' . (int) $request->input('item_id') : (string) $request->input('choice');
        [$type, $target] = array_pad(explode(':', $choice, 2), 2, null);

        $ok = match ($type) {
            'ignore' => $product->update(['ignored' => true]),
            'item' => $this->matchItem($feed, $product, (int) $target),
            'catalog' => CatalogProduct::where('module_id', $feed->store->module_id)->active()->whereKey((int) $target)->exists()
                && $product->update(['catalog_product_id' => (int) $target]),
            default => false,
        };
        $ok ? Toastr::success(translate('messages.feed_matched')) : Toastr::error(translate('messages.feed_match_failed'));

        return back();
    }

    private function matchItem(StoreFeed $feed, StoreFeedProduct $product, int $itemId): bool
    {
        return DB::table('items')->where('id', $itemId)->where('store_id', $feed->store_id)->exists()
            && !$feed->products()->where('item_id', $itemId)->exists()
            && $product->update(['item_id' => $itemId]);
    }

    private function feeds()
    {
        return StoreFeed::whereHas('store', fn ($q) => $q->where('module_id', Config::get('module.current_module_id')));
    }

    private function find(int $id): StoreFeed
    {
        return $this->feeds()->with('store')->findOrFail($id);
    }
}
