<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\CommunityPost;
use App\Models\Store;
use App\Services\AdminPanel\CommunityDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Services\Community;
use App\Services\SheetDownload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Maadi Community: polls, questions, events and announcements, and what people answered. */
class CommunityDeskController extends Controller
{
    public function index(Request $request)
    {
        $state = in_array($request->query('show'), CommunityDesk::STATES, true) ? $request->query('show') : 'running';

        return view('admin-views.grow.community', [
            'state' => $state, 'posts' => CommunityDesk::in($state)->with('zone')->withCount(['votes', 'ideas', 'interests'])->paginate(20)->withQueryString(),
            'counts' => collect(CommunityDesk::STATES)->mapWithKeys(fn ($each) => [$each => CommunityDesk::in($each)->reorder()->count()]),
            'zones' => CommunityDesk::zones(), 'settings' => Community::settings(),
        ]);
    }

    /** A new post, empty or a poll between what people wished for most. */
    public function create(Request $request)
    {
        $from = ctype_digit((string) $request->query('from')) ? CommunityDesk::posts()->where('ask', 'ideas')->find($request->query('from')) : null;
        $post = new CommunityPost(['kind' => $from ? 'poll' : 'announcement', 'ask' => $from ? 'choice' : 'none', 'zone_id' => $from?->zone_id ?? Scope::adminZone(), 'question_en' => $from?->question_en, 'question_ar' => $from?->question_ar, 'title_en' => $from?->title_en, 'title_ar' => $from?->title_ar]);
        $options = $from ? CommunityDesk::wishes($from)->take(4)->map(function ($wish) {
            $name = mb_substr($wish->named ?? $wish->example, 0, 100);

            return preg_match('/\p{Arabic}/u', $name) ? ['id' => null, 'en' => '', 'ar' => $name] : ['id' => null, 'en' => $name, 'ar' => ''];
        })->values()->all() : [];

        return view('admin-views.grow.community-post', ['post' => $post, 'options' => $options, 'zones' => CommunityDesk::zones(), 'mine' => Scope::adminZone(), 'answered' => false, 'store' => null, 'interested' => 0, 'votes' => null, 'ratings' => null, 'wishes' => null]);
    }

    public function show($post)
    {
        $post = self::own($post)->load('options');

        return view('admin-views.grow.community-post', [
            'post' => $post, 'options' => $post->options->map(fn ($option) => ['id' => $option->id, 'en' => (string) $option->name_en, 'ar' => (string) $option->name_ar])->all(),
            'zones' => CommunityDesk::zones(), 'mine' => Scope::adminZone(), 'answered' => CommunityDesk::answered($post), 'interested' => $post->interests()->count(),
            'store' => $post->button === 'store' ? Store::withoutGlobalScopes()->find($post->button_value) : null,
            'votes' => $post->ask === 'choice' ? CommunityDesk::votes($post) : null, 'ratings' => $post->ask === 'rating' ? CommunityDesk::ratings($post) : null, 'wishes' => $post->ask === 'ideas' ? CommunityDesk::wishes($post) : null,
        ]);
    }

    public function save(Request $request, $post = null): JsonResponse
    {
        $post = $post ? self::own($post)->load('options') : new CommunityPost;
        $mine = Scope::adminZone();
        $moment = 'nullable|date_format:Y-m-d\TH:i,Y-m-d\TH:i:s';
        $validator = Validator::make($request->all(), [
            'kind' => 'required|in:' . implode(',', CommunityPost::KINDS), 'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191', 'text_en' => 'nullable|string|max:3000', 'text_ar' => 'nullable|string|max:3000',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048', 'zone' => [$mine ? 'required' : 'nullable', 'integer', $mine ? "in:$mine" : 'exists:zones,id'], 'pinned' => 'nullable|boolean',
            'show_from' => $moment, 'show_until' => $moment, 'closes_at' => $moment,
            'starts_at' => 'exclude_unless:kind,event|required|date_format:Y-m-d\TH:i,Y-m-d\TH:i:s', 'ends_at' => "exclude_unless:kind,event|$moment",
            'venue_en' => 'nullable|string|max:191', 'venue_ar' => 'nullable|string|max:191', 'address' => 'nullable|string|max:500', 'point' => ['nullable', 'regex:/^\s*-?\d{1,2}(\.\d+)?\s*,\s*-?\d{1,3}(\.\d+)?\s*$/'],
            'ask' => 'required|in:' . implode(',', CommunityPost::ASKS), 'question_en' => 'nullable|string|max:191', 'question_ar' => 'nullable|string|max:191', 'notify' => 'nullable|boolean', 'results' => 'nullable|in:' . implode(',', CommunityPost::RESULTS),
            'option_en.*' => 'nullable|string|max:100', 'option_ar.*' => 'nullable|string|max:100', 'option_id.*' => 'nullable|integer',
            'outcome' => 'nullable|in:' . implode(',', CommunityPost::OUTCOMES), 'outcome_en' => 'nullable|string|max:500', 'outcome_ar' => 'nullable|string|max:500',
            'button' => 'required|in:' . implode(',', CommunityPost::BUTTONS), 'button_en' => 'nullable|string|max:60', 'button_ar' => 'nullable|string|max:60', 'link' => 'exclude_unless:button,link|required|url:http,https|max:255', 'store' => 'exclude_unless:button,store|required|integer',
        ], ['title_en.*' => __('admin.cm_wrong_title'), 'title_ar.*' => __('admin.cm_wrong_title'), 'image.*' => __('panel.picture_wrong'), 'zone.*' => __('admin.offer_wrong_zones'), 'starts_at.*' => __('admin.cm_wrong_start'), 'point.*' => __('admin.cm_wrong_point'), 'link.*' => __('panel.link_wrong'), 'store.*' => __('admin.word_store_missing'),
            'show_from.*' => __('admin.cm_wrong_dates'), 'show_until.*' => __('admin.cm_wrong_dates'), 'closes_at.*' => __('admin.cm_wrong_dates'), 'ends_at.*' => __('admin.cm_wrong_dates'), '*' => __('admin.cm_wrong_text')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $text = fn (string $key) => trim((string) ($said[$key] ?? '')) ?: null;
        $event = $said['kind'] === 'event';
        $asks = $said['ask'] !== 'none';
        if ($said['kind'] === 'poll' && !$asks) {
            return self::wrong(__('admin.cm_wrong_ask'), 'ask');
        }

        [$from, $starts, $ends] = [CommunityDesk::moment($text('show_from')) ?? $post->show_from ?? now()->startOfMinute(), $event ? CommunityDesk::moment($text('starts_at')) : null, $event ? CommunityDesk::moment($text('ends_at')) : null];
        $closes = $asks ? CommunityDesk::moment($text('closes_at')) : null;
        $until = CommunityDesk::moment($text('show_until')) ?? CommunityDesk::until($from, $starts, $ends, $closes);
        foreach (['ends_at' => $ends && $ends <= $starts, 'closes_at' => $closes && ($closes <= $from || $closes > $until), 'show_until' => $until <= $from || (!$post->exists && $until->isPast())] as $field => $bad) {
            if ($bad) {
                return self::wrong(__('admin.cm_wrong_dates'), $field);
            }
        }

        $answered = $post->exists && CommunityDesk::answered($post);
        if ($answered && $said['ask'] !== $post->ask) {
            return self::wrong(__('admin.cm_ask_stays'), 'ask');
        }
        $options = $said['ask'] === 'choice' ? CommunityDesk::options($said) : [];
        if ($said['ask'] === 'choice') {
            $kept = collect($options)->pluck('id')->filter();
            $named = collect($options)->every(fn ($option) => $option['en'] !== '' || $option['ar'] !== '');
            if ($answered && (!$named || count($options) !== $post->options->count() || $kept->sort()->values()->all() !== $post->options->pluck('id')->sort()->values()->all())) {
                return self::wrong(__('admin.cm_options_stay'), 'option_en[]');
            }
            $options = array_values(array_filter($options, fn ($option) => $option['en'] !== '' || $option['ar'] !== ''));
            if (count($options) < 2) {
                return self::wrong(__('admin.cm_wrong_options'), 'option_en[]');
            }
        }
        $store = $said['button'] === 'store' ? StoreDesk::joined()->find($said['store']) : null;
        if ($said['button'] === 'store' && !$store) {
            return self::wrong(__('admin.word_store_missing'), 'store');
        }
        if ($said['button'] !== 'none' && !$text('button_en') && !$text('button_ar')) {
            return self::wrong(__('admin.cm_wrong_button'), 'button_en');
        }
        $outcome = $asks && $post->exists ? ($said['outcome'] ?? 'none') : 'none';
        [$latitude, $longitude] = $event && $text('point') ? array_map(floatval(...), explode(',', $said['point'])) : [null, null];
        if (abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            return self::wrong(__('admin.cm_wrong_point'), 'point');
        }

        $new = !$post->exists;
        $before = $post->image;
        DB::transaction(function () use ($request, $post, $said, $text, $event, $asks, $from, $until, $starts, $ends, $closes, $options, $store, $outcome, $latitude, $longitude, $new) {
            $post->fill([
                'kind' => $said['kind'], 'zone_id' => $said['zone'] ?? null, 'pinned' => (bool) ($said['pinned'] ?? false), 'show_from' => $from, 'show_until' => $until,
                'title_en' => $text('title_en'), 'title_ar' => $text('title_ar'), 'text_en' => $text('text_en'), 'text_ar' => $text('text_ar'),
                'starts_at' => $starts, 'ends_at' => $ends, 'venue_en' => $event ? $text('venue_en') : null, 'venue_ar' => $event ? $text('venue_ar') : null, 'address' => $event ? $text('address') : null, 'latitude' => $latitude, 'longitude' => $longitude,
                'ask' => $said['ask'], 'question_en' => $asks ? $text('question_en') : null, 'question_ar' => $asks ? $text('question_ar') : null, 'closes_at' => $closes, 'results' => $said['results'] ?? 'after_close', 'notify' => (bool) ($said['notify'] ?? false),
                'outcome' => $outcome, 'outcome_en' => $outcome === 'none' ? null : $text('outcome_en'), 'outcome_ar' => $outcome === 'none' ? null : $text('outcome_ar'),
                'button' => $said['button'], 'button_value' => $store ? (string) $store->id : ($said['link'] ?? null), 'button_en' => $said['button'] === 'none' ? null : $text('button_en'), 'button_ar' => $said['button'] === 'none' ? null : $text('button_ar'),
            ] + ($new ? ['admin_id' => auth('admin')->id()] : []));
            if ($post->isDirty('outcome')) {
                $post->outcome_at = $outcome === 'none' ? null : now();
            }
            if ($request->hasFile('image')) {
                $post->image = Helpers::upload(Community::PICTURES . '/', 'png', $request->file('image'));
            }
            $post->save();
            $ids = [];
            foreach ($options as $position => $option) {
                // By the post's own options only: an id from elsewhere makes a new one.
                $row = $option['id'] ? $post->options()->whereKey($option['id'])->first() : null;
                $row ??= $post->options()->make();
                $row->fill(['name_en' => $option['en'] ?: null, 'name_ar' => $option['ar'] ?: null, 'position' => $position])->save();
                $ids[] = $row->id;
            }
            $post->options()->whereNotIn('id', $ids)->delete();
        });
        if ($before && $before !== $post->image) {
            Helpers::check_and_delete(Community::PICTURES . '/', $before);
        }

        return response()->json(['message' => __('admin.cm_saved')] + ($new ? ['to' => route('admin.grow.community.post', $post->id)] : []));
    }

    public function turn(Request $request, $post): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        self::own($post)->update(['is_on' => $on]);

        return response()->json(['message' => __($on ? 'admin.cm_on' : 'admin.cm_off')]);
    }

    /** What people answered is kept: such a post is switched off instead. */
    public function drop($post): JsonResponse
    {
        $post = self::own($post);
        if (CommunityDesk::answered($post)) {
            return self::wrong(__('admin.cm_kept'), 'post');
        }
        DB::transaction(function () use ($post) {
            $post->options()->delete();
            $post->interests()->delete();
            $post->delete();
        });
        $post->image && Helpers::check_and_delete(Community::PICTURES . '/', $post->image);

        return response()->json(['message' => __('admin.cm_gone'), 'to' => route('admin.grow.community')]);
    }

    /** "KFC", "kfc maadi" and "كنتاكي" are one wish. */
    public function group(Request $request, $post): JsonResponse
    {
        $post = self::own($post);
        $validator = Validator::make($request->all(), ['wishes' => 'required|array|max:200', 'wishes.*' => 'string|max:120', 'name' => 'required|string|max:100'], ['*' => __('admin.cm_wrong_group')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), 'name');
        }
        CommunityDesk::group($post, $request->input('wishes'), trim($request->input('name')));

        return response()->json(['message' => __('admin.cm_grouped'), 'to' => route('admin.grow.community.post', $post->id)]);
    }

    /** Everything people wrote or chose, without names. */
    public function file($post)
    {
        $post = self::own($post)->load('options');
        $names = $post->options->mapWithKeys(fn ($option) => [$option->id => $option->say()]);
        $titles = [__('admin.cm_file_answer'), __('admin.cm_file_more'), __('admin.cm_file_when')];
        $rows = $post->ask === 'ideas'
            ? $post->ideas()->orderBy('id')->lazy()->map(fn ($idea) => [$idea->text, (string) $idea->group_name, CommunityDesk::day($idea->created_at)])
            : $post->votes()->orderBy('id')->lazy()->map(fn ($vote) => [(string) ($vote->score ?? $names[$vote->community_option_id] ?? ''), (string) $vote->comment, CommunityDesk::day($vote->updated_at)]);

        return SheetDownload::make("community-$post->id.xlsx", $titles, $rows);
    }

    /** On or off for one area, and what it is called there. */
    public function settings(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['zone' => 'required|integer|in:' . (CommunityDesk::zones()->pluck('id')->implode(',') ?: 0), 'name_en' => 'required|string|max:40', 'name_ar' => 'nullable|string|max:40'], ['zone.*' => __('admin.offer_wrong_zones'), '*' => __('admin.cm_wrong_name')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $on = $request->boolean('on');
        Community::saveSettings((int) $said['zone'], $on, trim($said['name_en']), trim((string) ($said['name_ar'] ?? '')) ?: trim($said['name_en']));

        return response()->json(['message' => __($on ? 'admin.cm_area_on' : 'admin.cm_area_off')]);
    }

    private static function own($post): CommunityPost
    {
        return CommunityDesk::posts()->findOrFail($post);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
