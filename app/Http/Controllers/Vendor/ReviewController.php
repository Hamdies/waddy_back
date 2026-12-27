<?php

namespace App\Http\Controllers\Vendor;

use App\Models\BusinessSetting;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use App\Services\SheetDownload;
use App\Http\Controllers\Controller;
use Brian2694\Toastr\Facades\Toastr;

class ReviewController extends Controller
{
    /** Which reviews: all, waiting for an answer, or three stars and less. */
    private const SHOW = ['all', 'waiting', 'low'];

    private const UNANSWERED = "TRIM(COALESCE(reply, '')) = ''";

    public function index(Request $request)
    {
        $reviews = $this->reviews($request);
        // For the summary, whichever button is on.
        $rows = (clone $reviews)->selectRaw('rating, COUNT(*) AS total, SUM(' . self::UNANSWERED . ') AS unanswered')->groupBy('rating')->toBase()->get();
        $stars = array_map(fn ($stars) => (int) $rows->where('rating', $stars)->sum('total'), [5 => 5, 4 => 4, 3 => 3, 2 => 2, 1 => 1]);
        $total = array_sum($stars);

        return view('vendor-views.grow.reviews', [
            'reviews' => $this->shown($reviews, $request)->with(['customer' => fn ($query) => $query->withoutGlobalScopes(), 'item' => fn ($query) => $query->withoutGlobalScopes()->with(['storage', 'translations'])])
                ->latest()->latest('id')->paginate(20)->withQueryString(),
            'show' => self::show($request),
            'search' => self::typed($request),
            'stars' => $stars,
            'total' => $total,
            'average' => $total ? array_sum(array_map(fn ($star, $count) => $star * $count, array_keys($stars), $stars)) / $total : 0,
            'count' => ['all' => $total, 'waiting' => (int) $rows->sum('unanswered'), 'low' => $stars[1] + $stars[2] + $stars[3]],
            'canReply' => BusinessSetting::where('key', 'store_review_reply')->value('value') == '1',
        ]);
    }

    /** The store's reviews that fit the search. A review gets its store_id only with the reply, so it is found by its product. */
    private function reviews(Request $request): Builder
    {
        $words = array_filter(explode(' ', self::typed($request)), fn ($word) => $word !== '');

        return Review::whereHas('item', function ($query) use ($words) {
            $query->withoutGlobalScopes()->where('store_id', Helpers::get_store_id());
            foreach ($words as $word) {
                $like = '%' . addcslashes($word, '%_\\') . '%';
                $query->where(fn ($q) => $q->where('name', 'like', $like)->orWhereHas('translations', fn ($t) => $t->where('key', 'name')->where('value', 'like', $like)));
            }
        });
    }

    private function shown(Builder $reviews, Request $request): Builder
    {
        return match (self::show($request)) {
            'waiting' => $reviews->whereRaw(self::UNANSWERED),
            'low' => $reviews->where('rating', '<=', 3),
            default => $reviews,
        };
    }

    private static function show(Request $request): string
    {
        return in_array($request->query('show'), self::SHOW, true) ? $request->query('show') : 'all';
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('search')) ? trim($request->query('search')) : '';
    }

    public function reviewsExport(Request $request)
    {
        $reviews = $this->shown($this->reviews($request), $request)->latest();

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
