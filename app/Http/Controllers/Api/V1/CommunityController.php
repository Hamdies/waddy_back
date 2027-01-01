<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CommunityPost;
use App\Models\User;
use App\Services\Community;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Maadi Community in the customer app. Guests read, accounts answer. */
class CommunityController extends Controller
{
    /** What runs now. `enabled` false: the app shows nothing of it. */
    public function index(Request $request): JsonResponse
    {
        $zones = Community::on(Community::zones($request->header('zoneId')));

        return response()->json(['enabled' => $zones !== [], 'name' => $zones ? Community::name($zones[0]) : null, 'posts' => $zones ? Community::show(Community::running($zones), self::user()) : []]);
    }

    public function past(Request $request): JsonResponse
    {
        $zones = Community::on(Community::zones($request->header('zoneId')));
        if (!$zones) {
            return response()->json(['posts' => [], 'more' => false]);
        }
        $page = Community::past($zones)->simplePaginate(10);

        return response()->json(['posts' => Community::show(collect($page->items()), self::user()), 'more' => $page->hasMorePages()]);
    }

    public function show($post): JsonResponse
    {
        return response()->json(Community::one(self::found($post), self::user()));
    }

    public function vote(Request $request, $post): JsonResponse
    {
        $said = $request->validate(['option_id' => 'required|integer', 'change' => 'nullable|boolean']);

        return self::answer($post, $request, fn ($post, $user, $zone) => Community::vote($post, $user, (int) $said['option_id'], (bool) ($said['change'] ?? false), $zone));
    }

    public function rate(Request $request, $post): JsonResponse
    {
        $said = $request->validate(['score' => 'required|integer|between:1,5', 'comment' => 'nullable|string|max:500']);

        return self::answer($post, $request, fn ($post, $user, $zone) => Community::rate($post, $user, (int) $said['score'], $said['comment'] ?? null, $zone));
    }

    public function suggest(Request $request, $post): JsonResponse
    {
        $said = $request->validate(['text' => 'required|string|max:120']);

        return self::answer($post, $request, fn ($post, $user, $zone) => Community::suggest($post, $user, $said['text'], $zone));
    }

    public function interest(Request $request, $post): JsonResponse
    {
        return self::answer($post, $request, fn ($post, $user) => Community::interest($post, $user, $request->isMethod('POST')));
    }

    /** Does it and returns the post as it is now, also when it was refused, so the app needs no second request. */
    private static function answer($post, Request $request, callable $do): JsonResponse
    {
        $post = self::found($post);
        $wrong = $do($post, $request->user(), Community::zones($request->header('zoneId'))[0] ?? null);
        $now = Community::one($post, $request->user());

        return $wrong ? response()->json(['errors' => [['code' => $wrong, 'message' => __("community.$wrong")]], 'post' => $now], $wrong === 'already_voted' ? 409 : 422) : response()->json(['post' => $now]);
    }

    private static function found($post): CommunityPost
    {
        $post = CommunityPost::query()->out()->findOrFail($post);
        // Its community must be on: a link to a post must not open what the area does not have.
        abort_unless((bool) Community::on($post->zone_id ? [$post->zone_id] : array_keys(Community::settings())), 404);

        return $post;
    }

    /** The signed-in customer on a route that is open to guests too. */
    private static function user(): ?User
    {
        if (substr_count((string) request()->bearerToken(), '.') !== 2) {
            return null;
        }

        return rescue(fn () => auth('api')->user(), null, false); // an old token reads as a guest
    }
}
