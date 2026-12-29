<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\AdminPanel\ReviewDesk;
use App\Services\SheetDownload;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Customer reviews of all stores (AD-5): read, hide, and answer for the store. */
class ReviewDeskController extends Controller
{
    public function index(Request $request)
    {
        $with = self::asked($request);

        return view('admin-views.reviews.index', ['with' => $with, 'reviews' => ReviewDesk::page($with), 'store' => $with['store'] ? Store::find($with['store']) : null] + ReviewDesk::numbers($with));
    }

    public function file(Request $request)
    {
        $with = self::asked($request);
        $heads = [__('admin.col_number'), __('admin.find_store'), __('panel.col_product'), __('panel.review_order'), __('admin.find_customer'), __('admin.rev_stars'), __('admin.rev_words'), __('admin.rev_answer'), __('admin.col_state'), __('admin.col_day')];
        $rows = (function () use ($with) {
            foreach (ReviewDesk::all($with) as $row) {
                yield [$row->id, $row->store, (string) $row->item, $row->order_id, $row->who, $row->rating, (string) $row->comment, $row->answer, __($row->status ? 'admin.rev_shown' : 'admin.rev_is_hidden'), substr((string) $row->created_at, 0, 16)];
            }
        })();

        return SheetDownload::make('reviews-' . AppClock::now()->toDateString() . '.xlsx', $heads, $rows);
    }

    public function answer(Request $request, $review): JsonResponse
    {
        $words = trim((string) $request->validate(['reply' => 'nullable|string|max:2000'])['reply']);
        ReviewDesk::answer(ReviewDesk::find((int) $review), $words);

        return response()->json(['message' => __($words !== '' ? 'panel.need_review_done' : 'admin.rev_answer_gone')]);
    }

    public function turn(Request $request, $review): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        ReviewDesk::turn(ReviewDesk::find((int) $review), $on);

        return response()->json(['message' => __($on ? 'admin.rev_on' : 'admin.rev_off')]);
    }

    /** @return array{show: string, store: ?int, star: ?int, typed: string} */
    private static function asked(Request $request): array
    {
        $number = fn (string $key) => is_scalar($value = $request->query($key)) && preg_match('/^\d{1,9}$/', (string) $value) ? (int) $value : null;
        $star = $number('star');

        return ['show' => in_array($request->query('show'), ReviewDesk::SHOWS, true) ? $request->query('show') : 'all', 'store' => $number('store'), 'star' => $star >= 1 && $star <= 5 ? $star : null,
            'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : ''];
    }
}
