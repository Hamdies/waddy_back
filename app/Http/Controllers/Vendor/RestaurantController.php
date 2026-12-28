<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\StoreProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** RD-6: the store as customers see it: name, pictures, announcement, and how a shared link looks. */
class RestaurantController extends Controller
{
    public function view()
    {
        $store = Helpers::get_store_data();

        return view('vendor-views.store.page', [
            'store' => $store,
            'texts' => StoreProfile::texts($store),
            'commission' => StoreProfile::commission($store),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $wrong = StoreProfile::savePage($this->store(), $request);

        return $wrong ? $this->wrong($wrong) : response()->json(['message' => __('panel.shop_saved')]);
    }

    public function update_message(Request $request): JsonResponse
    {
        $text = trim((string) (is_string($request->input('announcement_message')) ? $request->input('announcement_message') : ''));
        if (mb_strlen($text) > 255) {
            return $this->wrong(__('panel.announcement_wrong_long'));
        }
        $store = $this->store();
        $store->announcement_message = $text === '' ? null : $text;
        // Written to be read: a new one is shown at once, an empty one is not shown.
        $store->announcement = $text === '' ? 0 : ($store->getOriginal('announcement_message') ? $store->announcement : 1);
        $store->save();

        return response()->json(['message' => __($text === '' ? 'panel.announcement_gone' : ($store->announcement ? 'panel.announcement_shown' : 'panel.announcement_kept'))]);
    }

    public function announcement(Request $request): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        $store = $this->store();
        if ($on && !$store->announcement_message) {
            return $this->wrong(__('panel.announcement_wrong_empty'));
        }
        $store->announcement = $on;
        $store->save();

        return response()->json(['message' => __($on ? 'panel.announcement_shown' : 'panel.announcement_hidden')]);
    }

    /** The title, text and picture of the store's link in search results and chats. */
    public function link(Request $request): JsonResponse
    {
        $wrong = StoreProfile::saveLink($this->store(), $request);

        return $wrong ? $this->wrong($wrong) : response()->json(['message' => __('panel.set_saved')]);
    }

    private function store(): Store
    {
        return Store::withoutGlobalScope('translate')->findOrFail(Helpers::get_store_id());
    }

    private function wrong(string $message): JsonResponse
    {
        return response()->json(['message' => $message], 422);
    }
}
