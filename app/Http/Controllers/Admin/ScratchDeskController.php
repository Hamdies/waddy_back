<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\ScratchBatch;
use App\Models\ScratchRange;
use App\Models\Zone;
use App\Services\AdminPanel\Scope;
use App\Services\ScratchCardService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Printed scratch cards in the order bags: boxes, who got which cards, and how many came back (AD-7). The rules are in ScratchCardService. */
class ScratchDeskController extends Controller
{
    public function index(Request $request)
    {
        $boxes = self::boxes()->with('zone')->withCount(['codes as winners', 'codes as typed' => fn ($q) => $q->whereNotNull('user_id'), 'codes as used' => fn ($q) => $q->whereNotNull('used_at')])->latest('id')->paginate(30);

        return view('admin-views.grow.scratch', ['boxes' => $boxes, 'zones' => Zone::orderBy('name')->get(), 'on' => ScratchCardService::enabled(), 'cap' => ScratchCardService::accountCap(), 'days' => ScratchCardService::capDays(), 'may' => !Scope::adminZone(), 'add' => $request->boolean('add')]);
    }

    public function show($box)
    {
        $box = self::boxes()->with('zone')->withCount(['codes as winners', 'codes as typed' => fn ($q) => $q->whereNotNull('user_id'), 'codes as used' => fn ($q) => $q->whereNotNull('used_at')])->findOrFail($box);

        return view('admin-views.grow.scratch-box', ['box' => $box, 'rows' => ScratchCardService::rangeReport($box), 'zones' => Zone::orderBy('name')->get(), 'on' => ScratchCardService::enabled(), 'may' => !Scope::adminZone(),
            'names' => ScratchRange::distinct()->orderBy('holder_name')->limit(200)->pluck('holder_name')]);
    }

    /** Boxes for every zone, and those of the person's own. */
    private static function boxes(): Builder
    {
        return ScratchBatch::when(Scope::adminZone(), fn ($q, $zone) => $q->where(fn ($any) => $any->whereNull('zone_id')->orWhere('zone_id', $zone)));
    }

    public function save(Request $request): JsonResponse
    {
        self::everywhere();
        if (!ScratchCardService::enabled()) {
            return self::wrong(__('admin.scr_is_off'), 'name');
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:50|unique:scratch_batches,name', 'quantity' => 'required|integer|min:1|max:20000', 'free' => 'required|integer|min:0|max:20000', 'less' => 'required|integer|min:0|max:20000',
            'value' => 'exclude_if:less,0|required|numeric|min:1|max:10000', 'least' => 'nullable|numeric|min:0|max:100000', 'use_before' => 'required|date_format:Y-m-d|after_or_equal:today', 'zone' => 'nullable|integer|exists:zones,id',
        ], ['name.unique' => __('admin.scr_wrong_twice'), 'name.*' => __('admin.scr_wrong_name'), 'quantity.*' => __('admin.scr_wrong_cards'), 'free.*' => __('admin.scr_wrong_winners'), 'less.*' => __('admin.scr_wrong_winners'), 'value.*' => __('admin.xp_wrong_value'), 'least.*' => __('admin.cash_wrong_least'), 'use_before.*' => __('admin.scr_wrong_day'), 'zone.*' => __('admin.scr_wrong_zone')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if ($said['free'] + $said['less'] > $said['quantity']) {
            return self::wrong(__('admin.scr_wrong_more'), 'free');
        }
        if ($said['free'] + $said['less'] < 1) {
            return self::wrong(__('admin.scr_wrong_winners'), 'free');
        }
        $box = ScratchCardService::generate(['name' => $said['name'], 'quantity' => $said['quantity'], 'free_delivery_winners' => $said['free'], 'discount_winners' => $said['less'], 'discount_value' => (float) ($said['value'] ?? 0),
            'discount_min_order' => $said['less'] > 0 ? (float) ($said['least'] ?? 0) : 0.0, 'use_before' => $said['use_before'], 'zone_id' => $said['zone'] ?? null]);

        return response()->json(['message' => __('admin.scr_saved'), 'to' => route('admin.grow.scratch.show', $box->id)]);
    }

    /** Off is always possible, a box can get lost. On needs the cards to be on and their day still to come. */
    public function turn(Request $request, $box): JsonResponse
    {
        self::everywhere();
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $box = ScratchBatch::findOrFail($box);
        if ($on && !ScratchCardService::enabled()) {
            return self::wrong(__('admin.scr_is_off'), 'status');
        }
        if ($on && $box->isExpired()) {
            return self::wrong(__('admin.scr_ended'), 'status');
        }
        $box->update(['active' => $on]);

        return response()->json(['message' => __($on ? 'admin.scr_box_on' : 'admin.scr_box_off'), 'to' => route('admin.grow.scratch.show', $box->id)]);
    }

    /** Later, never earlier: the day is printed on the cards. Coupons made from them move along. */
    public function extend(Request $request, $box): JsonResponse
    {
        self::everywhere();
        $box = ScratchBatch::findOrFail($box);
        $validator = Validator::make($request->all(), ['use_before' => 'required|date_format:Y-m-d|after:' . $box->use_before->toDateString()]);
        if ($validator->fails()) {
            return self::wrong(__('admin.scr_wrong_later', ['date' => $box->use_before->toDateString()]), 'use_before');
        }
        DB::transaction(function () use ($box, $request) {
            $box->update(['use_before' => $request->input('use_before')]);
            Coupon::whereIn('id', $box->codes()->whereNotNull('coupon_id')->select('coupon_id'))->update(['expire_date' => $box->use_before->toDateString()]);
        });

        return response()->json(['message' => __('admin.scr_extended')]);
    }

    /** For the printer: every card in the order of the press, with the codes. */
    public function file($box)
    {
        self::everywhere();
        $box = ScratchBatch::findOrFail($box);

        return response()->streamDownload(function () use ($box) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel shows the Arabic column
            fputcsv($out, ['card_no', 'batch', 'result', 'code', 'text_en', 'text_ar', 'use_before']);
            foreach (ScratchCardService::printRows($box) as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'scratch-cards-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $box->name) . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Which cards went to whom. */
    public function hand(Request $request, $box): JsonResponse
    {
        self::everywhere();
        $box = ScratchBatch::findOrFail($box);
        $validator = Validator::make($request->all(), [
            'from_no' => "required|integer|min:1|max:$box->quantity", 'to_no' => "required|integer|gte:from_no|max:$box->quantity", 'holder_type' => 'required|in:rider,store', 'holder_name' => 'required|string|max:100',
            'zone' => 'nullable|integer|exists:zones,id', 'handed_at' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:255',
        ], ['from_no.*' => __('admin.scr_wrong_numbers', ['count' => number_format($box->quantity)]), 'to_no.*' => __('admin.scr_wrong_numbers', ['count' => number_format($box->quantity)]), 'holder_name.*' => __('admin.scr_wrong_who'), 'zone.*' => __('admin.scr_wrong_zone'), 'notes.*' => __('admin.scr_wrong_note'), '*' => __('admin.scr_wrong_handed')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if ($other = $box->ranges()->where('from_no', '<=', $said['to_no'])->where('to_no', '>=', $said['from_no'])->first()) {
            return self::wrong(__('admin.scr_wrong_taken', ['name' => $other->holder_name, 'from' => $other->from_no, 'to' => $other->to_no]), 'from_no');
        }
        $box->ranges()->create(['holder_name' => trim($said['holder_name']), 'zone_id' => $said['zone'] ?? $box->zone_id, 'notes' => $said['notes'] ?? null] + array_diff_key($said, ['zone' => 1]));

        return response()->json(['message' => __('admin.scr_handed')]);
    }

    public function dropHand($box, $hand): JsonResponse
    {
        self::everywhere();
        ScratchRange::where('batch_id', $box)->findOrFail($hand)->delete();

        return response()->json(['message' => __('admin.scr_hand_gone')]);
    }

    public function rules(Request $request): JsonResponse
    {
        self::everywhere();
        $validator = Validator::make($request->all(), ['cap' => 'required|integer|min:1|max:100', 'days' => 'required|integer|min:1|max:365']);
        if ($validator->fails()) {
            return self::wrong(__('admin.scr_wrong_rules'), $validator->errors()->keys()[0]);
        }
        ScratchCardService::saveSettings($request->boolean('on'), (int) $request->input('cap'), (int) $request->input('days'));

        return response()->json(['message' => __('admin.scr_rules_saved')]);
    }

    /** What a card costs is Waddy's money, and its codes are worth money: people of one zone only look. */
    private static function everywhere(): void
    {
        abort_if((bool) Scope::adminZone(), 403);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
