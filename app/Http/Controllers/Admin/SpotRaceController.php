<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPanel\Settings;
use App\Services\AdminPanel\SpotsDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\PlacesToVisit\Entities\PlaceDrawEntrant;
use Modules\PlacesToVisit\Entities\PlacePrize;
use Modules\PlacesToVisit\Entities\PlaceWinner;
use Modules\PlacesToVisit\Services\PrizeRedemptionService;
use Modules\PlacesToVisit\Services\RaceClock;
use Modules\PlacesToVisit\Services\WinnerService;

/** The race of Waddy Spots: this week, past winners with their vouchers, and the rules (AD-7). */
class SpotRaceController extends Controller
{
    public function week()
    {
        $period = RaceClock::period();
        $board = SpotsDesk::board($period, 1000);
        $winner = SpotsDesk::champion();
        $draw = $winner ? ['winner' => $winner, 'pool' => (int) PlaceDrawEntrant::where('place_winner_id', $winner->id)->max('total_entrants'), 'vouchers' => PlacePrize::with('user')->where('place_winner_id', $winner->id)->orderBy('id')->get()] : null;

        return view('admin-views.grow.spots', [
            'period' => $period, 'ends' => RaceClock::lockTime(), 'board' => $board->take(10), 'votes' => $board->sum('votes'), 'raced' => $board->count(),
            'places' => SpotsDesk::places()->active()->count(), 'waiting' => SpotsDesk::waiting(), 'draw' => $draw, 'unclosed' => SpotsDesk::unclosed(), 'rules' => Settings::raceValues(),
        ]);
    }

    /** It closes by itself every Friday; this is for the week it did not. */
    public function close(): JsonResponse
    {
        if (!RaceClock::isOpen()) {
            return self::wrong(__('admin.sp_closed_now'), 'week');
        }
        $crowned = app(WinnerService::class)->closePeriod();
        SpotsDesk::refresh(RaceClock::lastClosedPeriod());
        if ($crowned->isEmpty()) {
            return self::wrong(__('admin.sp_close_none'), 'week');
        }

        return response()->json(['message' => __('admin.sp_closed', ['place' => SpotsDesk::name($crowned->first()->place)])]);
    }

    public function winners(Request $request)
    {
        $show = in_array($request->query('show'), ['open', 'used', 'over'], true) ? $request->query('show') : 'weeks';
        $typed = is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
        if ($show !== 'weeks' || $typed !== '') {
            return view('admin-views.grow.spot-winners', ['show' => $show, 'typed' => $typed, 'vouchers' => SpotsDesk::vouchers($show, $typed)->paginate(SpotsDesk::PER_PAGE)->withQueryString()]);
        }
        $weeks = PlaceWinner::with('place.translations')->whereNull('zone_id')->orderByRaw("period like '____-W__' desc")->orderByDesc('period')->orderByDesc('id')->paginate(12);

        return view('admin-views.grow.spot-winners', [
            'show' => $show, 'typed' => '', 'weeks' => $weeks,
            'areas' => PlaceWinner::with(['place.translations', 'zone'])->whereNotNull('zone_id')->whereIn('period', $weeks->pluck('period'))->orderByDesc('votes_count')->get()->groupBy('period'),
            'prizes' => PlacePrize::with('user')->whereIn('place_winner_id', $weeks->pluck('id'))->orderBy('id')->get()->groupBy('place_winner_id'),
        ]);
    }

    /** The place gave the prize but could not open its page. */
    public function used(Request $request, $voucher): JsonResponse
    {
        $prize = PlacePrize::with('place')->findOrFail($voucher);
        $answer = app(PrizeRedemptionService::class)->redeem($prize->code, $prize->place, $request->ip());

        return $answer['success'] ? response()->json(['message' => __('admin.sp_voucher_used_now', ['code' => $prize->code])])
            : self::wrong(__($answer['code'] === 'already_redeemed' ? 'admin.sp_voucher_was_used' : 'admin.sp_voucher_is_over'), 'voucher');
    }

    public function rules()
    {
        return view('admin-views.grow.spot-rules', ['rules' => Settings::raceValues()]);
    }

    public function saveRules(Request $request): JsonResponse
    {
        $rules = array_merge(...array_values(SpotsDesk::RULES));
        $checks = $words = [];
        foreach ($rules as $key => [$least, $most]) {
            $checks[$key] = ['required', 'integer', "min:$least", "max:$most"];
            $words["$key.*"] = __('admin.sp_wrong_rule', ['name' => __("admin.sp_rule_$key"), 'least' => $least, 'most' => number_format($most)]);
        }
        $validator = Validator::make($request->all(), $checks, $words);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        SpotsDesk::saveRules(array_map(intval(...), $validator->validated()) + ['open' => $request->boolean('open'), 'prizeEnabled' => $request->boolean('prizeEnabled')]);

        return response()->json(['message' => __('admin.sp_rules_saved')]);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
