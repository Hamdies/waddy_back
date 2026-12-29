<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Level;
use App\Models\LevelPrize;
use App\Models\Store;
use App\Models\UserChallenge;
use App\Models\UserLevelPrize;
use App\Models\XpChallenge;
use App\Models\XpSetting;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Services\AdminPanel\XpDesk;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** What customers collect for ordering: levels with prizes, challenges, and the rules (AD-7). */
class XpDeskController extends Controller
{
    public function levels()
    {
        return view('admin-views.grow.xp', ['levels' => Level::with('prizes')->orderBy('level_number')->get(), 'here' => XpDesk::here(), 'held' => XpDesk::held(), 'kinds' => StoreDesk::kinds(), 'on' => XpSetting::isEnabled(), 'may' => !Scope::adminZone()]);
    }

    public function saveLevel(Request $request, $level): JsonResponse
    {
        self::everywhere();
        $level = Level::findOrFail($level);
        $validator = Validator::make($request->all(), [
            'name_en' => 'required_without:name_ar|nullable|string|max:100', 'name_ar' => 'nullable|string|max:100', 'text_en' => 'nullable|string|max:500', 'text_ar' => 'nullable|string|max:500',
            'starts' => 'required|integer|min:0|max:100000000', 'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], ['name_en.*' => __('admin.bonus_wrong_name'), 'name_ar.*' => __('admin.bonus_wrong_name'), 'text_en.*' => __('admin.xp_wrong_text'), 'text_ar.*' => __('admin.xp_wrong_text'), 'starts.*' => __('admin.xp_wrong_starts'), 'image.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return self::failed($validator);
        }
        $said = $validator->validated();
        [$below, $above] = XpDesk::around($level);
        if ($below && $said['starts'] <= $below->xp_required) {
            return self::wrong(__('admin.xp_wrong_below', ['level' => $below->level_number, 'count' => number_format($below->xp_required)]), 'starts');
        }
        if ($above && $said['starts'] >= $above->xp_required) {
            return self::wrong(__('admin.xp_wrong_above', ['level' => $above->level_number, 'count' => number_format($above->xp_required)]), 'starts');
        }
        DB::transaction(function () use ($request, $level, $said) {
            if ($request->hasFile('image')) {
                $level->badge_image = $level->badge_image ? Helpers::update('level/', $level->badge_image, 'png', $request->file('image')) : Helpers::upload('level/', 'png', $request->file('image'));
            }
            $level->xp_required = $said['starts'];
            StoreWords::write($level, 'name', ['en' => $said['name_en'] ?? '', 'ar' => $said['name_ar'] ?? '']);
            StoreWords::write($level, 'description', ['en' => $said['text_en'] ?? '', 'ar' => $said['text_ar'] ?? '']);
            $level->save();
        });

        return response()->json(['message' => __('admin.xp_level_saved')]);
    }

    public function turnLevel(Request $request, $level): JsonResponse
    {
        self::everywhere();
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        Level::findOrFail($level)->update(['status' => $on]);

        return response()->json(['message' => __($on ? 'admin.xp_level_on' : 'admin.xp_level_off')]);
    }

    // -------------------------------------------------------------------- prizes

    public function savePrize(Request $request, $level, $prize = null): JsonResponse
    {
        self::everywhere();
        $level = Level::findOrFail($level);
        $prize = $prize ? $level->prizes()->findOrFail($prize) : new LevelPrize(['level_id' => $level->id, 'status' => 1, 'usage_limit' => 1]);
        $kinds = StoreDesk::kinds()->pluck('id');
        $validator = Validator::make($request->all(), [
            'title_en' => 'required_without:title_ar|nullable|string|max:100', 'title_ar' => 'nullable|string|max:100', 'kind' => 'required|in:' . implode(',', XpDesk::PRIZES),
            'value' => 'exclude_unless:kind,discount,wallet_credit|required|numeric|min:1|max:10000', 'least' => 'exclude_unless:kind,free_delivery,discount|nullable|numeric|min:0|max:100000',
            'modules' => 'exclude_unless:kind,free_delivery,discount|nullable|array', 'modules.*' => 'integer|in:' . $kinds->implode(','), 'valid' => 'exclude_if:kind,badge|required|integer|min:1|max:365',
        ], ['title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'kind.*' => __('admin.xp_wrong_prize'), 'value.*' => __('admin.xp_wrong_value'), 'least.*' => __('admin.cash_wrong_least'), 'valid.*' => __('admin.xp_wrong_valid'), '*' => __('admin.word_kind_missing')]);
        if ($validator->fails()) {
            return self::failed($validator);
        }
        $said = $validator->validated();
        $modules = array_values(array_map(intval(...), array_unique($said['modules'] ?? [])));
        if (count($modules) === $kinds->count()) {
            $modules = []; // every kind, also one that comes later
        }
        // A discount becomes a coupon, and a coupon has one kind of store or all of them.
        if ($said['kind'] === 'discount' && count($modules) > 1) {
            return self::wrong(__('admin.xp_wrong_kinds'), 'modules');
        }
        DB::transaction(function () use ($prize, $said, $modules) {
            if ($prize->exists && $prize->prize_type !== $said['kind']) {
                $prize->description = null; // it told about the old one
            }
            $prize->fill(['prize_type' => $said['kind'], 'value' => $said['value'] ?? null, 'min_order_amount' => ($said['least'] ?? 0) ?: null, 'applicable_modules' => $modules ?: null, 'is_claimable' => $said['kind'] !== 'badge', 'validity_days' => $said['valid'] ?? 30]);
            $prize->title = ($said['title_en'] ?? '') ?: $said['title_ar'];
            $prize->save();
            StoreWords::write($prize, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            $prize->save();
        });

        return response()->json(['message' => __('admin.xp_prize_saved')]);
    }

    public function turnPrize(Request $request, $level, $prize): JsonResponse
    {
        self::everywhere();
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $prize = LevelPrize::where('level_id', $level)->findOrFail($prize);
        if ($on && XpDesk::broken($prize)) {
            return self::wrong(__('admin.xp_prize_broken'), 'status');
        }
        $prize->update(['status' => $on]);

        return response()->json(['message' => __($on ? 'admin.xp_prize_on' : 'admin.xp_prize_off')]);
    }

    /** Deleting it takes it from everybody who won it too, so only a prize that nobody won goes. */
    public function dropPrize($level, $prize): JsonResponse
    {
        self::everywhere();
        $prize = LevelPrize::where('level_id', $level)->findOrFail($prize);
        if ($many = UserLevelPrize::where('level_prize_id', $prize->id)->count()) {
            return self::wrong(trans_choice('admin.xp_prize_won', $many, ['count' => number_format($many)]), 'prize');
        }
        DB::transaction(function () use ($prize) {
            $prize->translations()->delete();
            $prize->delete();
        });

        return response()->json(['message' => __('admin.xp_prize_gone')]);
    }

    // ---------------------------------------------------------------- challenges

    public function challenges(Request $request)
    {
        $challenges = XpChallenge::withCount(['userChallenges as taken', 'userChallenges as finished' => fn ($q) => $q->whereIn('status', ['completed', 'claimed'])])->orderByDesc('status')->orderBy('frequency')->orderByDesc('id')->paginate(30);
        $stores = Store::withoutGlobalScopes()->with('translations')->whereIn('id', $challenges->map(fn ($challenge) => $challenge->conditions['store_id'] ?? null)->filter()->unique())->get()->keyBy('id');
        $asked = fn (string $often) => XpChallenge::where(['status' => 1, 'frequency' => $often])->whereIn('challenge_type', XpDesk::CHALLENGES)->exists();

        return view('admin-views.grow.challenges', ['challenges' => $challenges, 'stores' => $stores, 'on' => XpSetting::isEnabled(), 'missing' => array_filter(['daily', 'weekly'], fn ($often) => !$asked($often)), 'may' => !Scope::adminZone(), 'add' => $request->boolean('add')]);
    }

    public function saveChallenge(Request $request, $challenge = null): JsonResponse
    {
        self::everywhere();
        $challenge = $challenge ? XpChallenge::findOrFail($challenge) : new XpChallenge(['status' => 1]);
        $validator = Validator::make($request->all(), [
            'title_en' => 'required_without:title_ar|nullable|string|max:100', 'title_ar' => 'nullable|string|max:100', 'text_en' => 'nullable|string|max:300', 'text_ar' => 'nullable|string|max:300',
            'kind' => 'required|in:' . implode(',', XpDesk::CHALLENGES), 'amount' => 'exclude_unless:kind,min_order_amount|required|integer|min:1|max:100000', 'orders' => 'exclude_unless:kind,multiple_orders|required|integer|min:2|max:50',
            'store' => 'exclude_if:kind,new_store|nullable|integer|exists:stores,id', 'often' => 'required|in:daily,weekly', 'points' => 'required|integer|min:1|max:' . XpDesk::MOST, 'hours' => 'nullable|integer|min:1|max:720',
        ], ['title_en.*' => __('admin.bonus_wrong_name'), 'title_ar.*' => __('admin.bonus_wrong_name'), 'text_en.*' => __('admin.xp_wrong_line'), 'text_ar.*' => __('admin.xp_wrong_line'), 'amount.*' => __('admin.xp_wrong_amount'), 'orders.*' => __('admin.xp_wrong_orders'),
            'store.*' => __('admin.word_store_missing'), 'points.*' => __('admin.xp_give_wrong', ['most' => number_format(XpDesk::MOST)]), 'hours.*' => __('admin.xp_wrong_hours'), '*' => __('admin.xp_wrong_prize')]);
        if ($validator->fails()) {
            return self::failed($validator);
        }
        $said = $validator->validated();
        $with = array_filter(['min_amount' => (int) ($said['amount'] ?? 0), 'order_count' => (int) ($said['orders'] ?? 0), 'store_id' => (int) ($said['store'] ?? 0)]);
        DB::transaction(function () use ($challenge, $said, $with) {
            $challenge->fill(['challenge_type' => $said['kind'], 'frequency' => $said['often'], 'conditions' => $with, 'xp_reward' => $said['points'], 'time_limit_hours' => ($said['hours'] ?? 0) ?: ($said['often'] === 'weekly' ? 168 : 24)]);
            $title = ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? ''];
            // The app writes a line under the name: without one, what to do.
            $text = ['en' => $said['text_en'] ?? '', 'ar' => $said['text_ar'] ?? ''];
            foreach ($text as $language => $line) {
                $text[$language] = trim($line) !== '' ? $line : XpDesk::line($challenge, $language);
            }
            $challenge->forceFill(['title' => $title['en'] ?: $title['ar'], 'description' => $text['en']])->save();
            StoreWords::write($challenge, 'title', $title);
            StoreWords::write($challenge, 'description', $text);
            $challenge->save();
        });

        return response()->json(['message' => __('admin.xp_challenge_saved')]);
    }

    public function turnChallenge(Request $request, $challenge): JsonResponse
    {
        self::everywhere();
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $challenge = XpChallenge::findOrFail($challenge);
        if ($on && !in_array($challenge->challenge_type, XpDesk::CHALLENGES, true)) {
            return self::wrong(__('admin.xp_challenge_broken'), 'status');
        }
        $challenge->update(['status' => $on]);

        return response()->json(['message' => __($on ? 'admin.xp_challenge_on' : 'admin.xp_challenge_off')]);
    }

    /** Deleting it also deletes what customers did for it, so only one that nobody has goes. */
    public function dropChallenge($challenge): JsonResponse
    {
        self::everywhere();
        $challenge = XpChallenge::findOrFail($challenge);
        if ($many = UserChallenge::where('xp_challenge_id', $challenge->id)->count()) {
            return self::wrong(trans_choice('admin.xp_challenge_taken', $many, ['count' => number_format($many)]), 'challenge');
        }
        DB::transaction(function () use ($challenge) {
            $challenge->translations()->delete();
            $challenge->delete();
        });

        return response()->json(['message' => __('admin.xp_challenge_gone')]);
    }

    // ----------------------------------------------------------- customers, rules

    public function people(Request $request)
    {
        $show = in_array($request->query('show'), XpDesk::SHOWS, true) ? $request->query('show') : 'all';
        $typed = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';

        return view('admin-views.grow.xp-people', ['show' => $show, 'typed' => $typed, 'people' => XpDesk::people($show, $typed), 'levels' => Level::orderBy('level_number')->get()->keyBy('level_number')]);
    }

    public function rules()
    {
        return view('admin-views.grow.xp-rules', ['rules' => XpDesk::rules(), 'may' => !Scope::adminZone()]);
    }

    public function saveRules(Request $request): JsonResponse
    {
        self::everywhere();
        $checks = array_map(fn ($rule) => ['required', $rule[2] ? 'integer' : 'numeric', 'min:0', "max:$rule[1]"], XpDesk::RULES);
        $words = [];
        foreach (XpDesk::RULES as $key => [, $most]) {
            $words["$key.*"] = __('admin.xp_wrong_rule', ['name' => __("admin.xp_rule_$key"), 'most' => $most]);
        }
        $validator = Validator::make($request->all(), $checks + ['times' => 'exclude_unless:happy,1|required|numeric|min:1.1|max:10', 'end_day' => 'exclude_unless:happy,1|nullable|required_with:end_time|date_format:Y-m-d', 'end_time' => 'exclude_unless:happy,1|nullable|date_format:H:i'],
            $words + ['times.*' => __('admin.xp_wrong_times'), '*' => __('admin.xp_wrong_ends')]);
        if ($validator->fails()) {
            return self::failed($validator);
        }
        $said = $validator->validated();
        $happy = $request->boolean('happy');
        $ends = $happy && !empty($said['end_day']) ? Carbon::parse($said['end_day'] . ' ' . ($said['end_time'] ?? '23:59')) : null;
        if ($ends?->isPast()) {
            return self::wrong(__('admin.xp_wrong_ends'), 'end_day');
        }
        DB::transaction(function () use ($request, $said, $happy, $ends) {
            foreach (array_intersect_key($said, XpDesk::RULES) as $key => $value) {
                XpSetting::setValue($key, $value + 0);
            }
            XpSetting::setValue('leveling_status', (int) $request->boolean('on'));
            XpSetting::setValue('multiplier_event_active', (int) $happy);
            if ($happy) {
                XpSetting::setValue('multiplier_event_multiplier', $said['times'] + 0);
                XpSetting::setValue('multiplier_event_ends_at', $ends?->format('Y-m-d H:i:s') ?? '');
            }
        });
        XpSetting::flushCache();

        return response()->json(['message' => __('admin.xp_rules_saved')]);
    }

    /** XP counts in every zone: people of one zone only read it. */
    private static function everywhere(): void
    {
        abort_if((bool) Scope::adminZone(), 403);
    }

    private static function failed($validator): JsonResponse
    {
        return self::wrong($validator->errors()->first(), explode('.', $validator->errors()->keys()[0])[0]);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
