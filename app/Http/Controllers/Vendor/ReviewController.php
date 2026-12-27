<?php

namespace App\Http\Controllers\Vendor;

use App\Models\Review;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use App\Services\SheetDownload;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $key = explode(' ', $request['search']);
        $reviews = Review::whereHas('item', function($query) use($key){
            return $query->where('store_id', Helpers::get_store_id())->when(isset($key) , function($query) use($key){
                foreach ($key as $value) {
                    $query->Where('name', 'like', "%{$value}%");
                }
            });
        })

        ->latest()->paginate(config('default_pagination'));
        return view('vendor-views.review.index', compact('reviews'));
    }
    public function reviewsExport(Request $request)
    {
        $key = explode(' ', $request['search']);
        $reviews = Review::whereHas('item', function($query) use($key){
            return $query->where('store_id', Helpers::get_store_id())->when(isset($key) , function($query) use($key){
                foreach ($key as $value) {
                    $query->Where('name', 'like', "%{$value}%");
                }
            });
        })

        ->latest();

        $rows = (function () use ($reviews) {
            $line = 0;
            foreach ($reviews->toBase()->pluck('reviews.id')->chunk(500) as $ids) {
                $group = Review::with(['item', 'customer'])->whereIn('id', $ids)->get()->keyBy('id');
                foreach ($ids as $id) {
                    if ($review = $group->get($id)) {
                        yield [++$line, $review->review_id, $review->item?->name, $review->order_id,
                            $review->customer ? trim($review->customer->f_name . ' ' . $review->customer->l_name) . " ({$review->customer->phone})" : translate('messages.customer_not_found'),
                            $review->rating, $review->comment, Helpers::time_date_format($review->created_at)];
                    }
                }
            }
        })();
        $titles = ['messages.#', 'messages.Review_Id', 'messages.item', 'messages.order_id', 'messages.reviewer', 'messages.rating', 'messages.review', 'messages.date'];

        return SheetDownload::make($request->export_type === 'csv' ? 'ReviewsExport.csv' : 'ReviewsExport.xlsx', array_map('translate', $titles), $rows);
    }

    public function update_reply(Request $request, $id)
    {
        $request->validate([
            'reply' => 'required|max:65000',
        ]);

        $review = Review::whereHas('item', fn ($query) => $query->where('store_id', Helpers::get_store_id()))->findOrFail($id);
        $review->reply = $request->reply;
        $review->replied_at = now();
        $review->store_id = Helpers::get_store_id();
        $review->save();

        if ($request->expectsJson()) {
            return response()->json(['message' => __('panel.need_review_done')]);
        }
        Toastr::success(translate('messages.review_reply_updated'));
        return to_route('vendor.reviews');
    }
}
