<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\AdminPanel\SpotsDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\PlacesToVisit\Entities\PlaceReview;
use Modules\PlacesToVisit\Entities\PlaceSubmission;
use Modules\PlacesToVisit\Entities\PlaceVote;
use Modules\PlacesToVisit\Entities\PlaceVoteReport;
use Modules\PlacesToVisit\Services\RaceClock;

/** What customers say in Waddy Spots: votes, reviews, and places they send in (AD-7). */
class SpotVoiceController extends Controller
{
    public function votes(Request $request)
    {
        $show = in_array($request->query('show'), ['out', 'people'], true) ? $request->query('show') : 'all';
        $typed = self::typed($request);
        if ($show === 'people') {
            return view('admin-views.grow.spot-votes', ['show' => $show, 'typed' => $typed, 'people' => SpotsDesk::voters($typed)->paginate(SpotsDesk::PER_PAGE)->withQueryString()]);
        }
        $weeks = SpotsDesk::weeks();
        $week = in_array($request->query('week'), $weeks, true) ? $request->query('week') : RaceClock::period();
        $place = ctype_digit((string) $request->query('place')) ? SpotsDesk::places()->with('translations')->find($request->query('place')) : null;

        return view('admin-views.grow.spot-votes', [
            'show' => $show, 'typed' => $typed, 'weeks' => $weeks, 'week' => $week, 'place' => $place,
            'votes' => SpotsDesk::votes(['show' => $show, 'week' => $week, 'place' => $place?->id, 'typed' => $typed])->paginate(SpotsDesk::PER_PAGE)->withQueryString(),
        ]);
    }

    /** Only votes of the running week can change who wins: a closed week keeps its winner. */
    public function count(Request $request, $vote): JsonResponse
    {
        $counts = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $vote = PlaceVote::findOrFail($vote);
        if ($vote->period !== RaceClock::period()) {
            return self::wrong(__('admin.sp_vote_closed'), 'status');
        }
        $vote->update(['is_flagged' => !$counts]);
        SpotsDesk::refresh();

        return response()->json(['message' => __($counts ? 'admin.sp_vote_in' : 'admin.sp_vote_out')]);
    }

    public function reviews(Request $request)
    {
        $reported = SpotsDesk::reviews('reported')->count();
        $show = $request->query('show');
        // Reported ones come first: that is what waits for somebody.
        $show = in_array($show, ['reported', 'hidden', 'all'], true) ? $show : ($reported ? 'reported' : 'all');
        $typed = self::typed($request);
        $reviews = SpotsDesk::reviews($show, $typed)->paginate(20)->withQueryString();

        return view('admin-views.grow.spot-reviews', ['show' => $show, 'typed' => $typed, 'reported' => $reported, 'reviews' => $reviews, 'reports' => PlaceVoteReport::whereIn('vote_id', $reviews->pluck('id'))->orderBy('id')->get()->groupBy('vote_id')]);
    }

    /** Hidden or shown, somebody has looked at it: its reports are answered. */
    public function turnReview(Request $request, $review): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $review = PlaceReview::findOrFail($review);
        DB::transaction(function () use ($review, $on) {
            $review->update(['is_flagged' => !$on]);
            PlaceVoteReport::where('vote_id', $review->id)->delete();
        });
        SpotsDesk::refresh();

        return response()->json(['message' => __($on ? 'admin.sp_review_on' : 'admin.sp_review_off')]);
    }

    public function dropReview($review): JsonResponse
    {
        $review = PlaceReview::findOrFail($review);
        $file = $review->getRawOriginal('image');
        DB::transaction(function () use ($review) {
            PlaceVoteReport::where('vote_id', $review->id)->delete();
            $review->delete();
        });
        if ($file) {
            Helpers::check_and_delete('place_reviews/', $file);
        }
        SpotsDesk::refresh();

        return response()->json(['message' => __('admin.sp_review_gone')]);
    }

    public function ideas(Request $request)
    {
        $show = in_array($request->query('show'), ['accepted', 'refused'], true) ? $request->query('show') : 'waiting';

        return view('admin-views.grow.spot-ideas', ['show' => $show, 'ideas' => SpotsDesk::ideas($show)->paginate(20)->withQueryString()]);
    }

    public function refuse(Request $request, $idea): JsonResponse
    {
        $note = $request->validate(['note' => 'nullable|string|max:500'])['note'] ?? null;
        $done = PlaceSubmission::whereKey($idea)->pending()->update(['status' => 'rejected', 'admin_note' => $note]);

        return $done ? response()->json(['message' => __('admin.sp_idea_refused')]) : self::wrong(__('admin.sp_idea_answered'), 'idea');
    }

    public function dropIdea($idea): JsonResponse
    {
        $idea = PlaceSubmission::findOrFail($idea);
        $file = $idea->getRawOriginal('image');
        $idea->delete();
        if ($file) {
            Helpers::check_and_delete('place_submissions/', $file);
        }

        return response()->json(['message' => __('admin.sp_idea_gone')]);
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
