<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryMan;
use App\Models\DMVehicle;
use App\Services\AdminPanel\RiderReviewDesk;
use App\Services\SheetDownload;
use App\Support\AppClock;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Reviews of riders, and the vehicles they ride (AD-6). */
class RiderThingsController extends Controller
{
    // ----------------------------------------------------------------- reviews

    public function reviews(Request $request)
    {
        $with = self::asked($request);

        return view('admin-views.people.rider-reviews', ['with' => $with, 'reviews' => RiderReviewDesk::page($with)] + RiderReviewDesk::numbers($with));
    }

    public function reviewsFile(Request $request)
    {
        $with = self::asked($request);
        $heads = [__('admin.col_number'), __('admin.find_rider'), __('admin.col_order'), __('admin.find_customer'), __('admin.rev_stars'), __('admin.rev_words'), __('admin.col_state'), __('admin.col_day')];

        return SheetDownload::make('rider-reviews-' . AppClock::now()->toDateString() . '.xlsx', $heads, (function () use ($with) {
            foreach (RiderReviewDesk::rows($with)->lazy(500) as $row) {
                $row = RiderReviewDesk::present($row);
                yield [$row->id, $row->rider, $row->order_id, $row->who, $row->rating, (string) $row->comment, __($row->status ? 'admin.rev_shown' : 'admin.rev_is_hidden'), $row->created_at ? MoneyController::moment($row->created_at) : ''];
            }
        })());
    }

    public function turnReview(Request $request, $review): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        RiderReviewDesk::turn((int) $review, $on);

        return response()->json(['message' => __($on ? 'admin.rrev_on' : 'admin.rrev_off')]);
    }

    private static function asked(Request $request): array
    {
        $number = fn (string $key) => is_string($value = $request->query($key)) && preg_match('/^\d{1,9}$/', $value) ? (int) $value : null;
        $star = $number('star');

        return ['show' => in_array($request->query('show'), RiderReviewDesk::SHOWS, true) ? $request->query('show') : 'all', 'rider' => $number('rider'), 'star' => $star >= 1 && $star <= 5 ? $star : null,
            'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : ''];
    }

    // ---------------------------------------------------------------- vehicles

    /** An order goes to riders whose vehicle covers its distance (between two vehicles: the next one, farther than all: every rider); the customer pays the vehicle's extra. */
    public function vehicles()
    {
        $vehicles = DMVehicle::withoutGlobalScope('translate')->with('translations')->orderBy('starting_coverage_area')->get();
        $riders = self::riding()->groupBy('vehicle_id')->selectRaw('vehicle_id, COUNT(*) AS many')->pluck('many', 'vehicle_id');

        return view('admin-views.people.vehicles', ['vehicles' => $vehicles, 'riders' => $riders]);
    }

    /** Riders of all zones: the vehicles are for everybody. */
    private static function riding(): \Illuminate\Database\Query\Builder
    {
        return DB::table('delivery_men')->whereNotNull('vehicle_id');
    }

    public function saveVehicle(Request $request, $vehicle = null): JsonResponse
    {
        $vehicle = $vehicle ? DMVehicle::withoutGlobalScope('translate')->findOrFail($vehicle) : new DMVehicle(['status' => 1]);
        $validator = Validator::make($request->all(), [
            'en' => 'required_without:ar|nullable|string|max:191', 'ar' => 'nullable|string|max:191', 'from' => 'required|numeric|min:0|max:100000', 'to' => 'required|numeric|gt:from|max:100000', 'extra' => 'nullable|numeric|min:0|max:100000',
        ], ['en.*' => __('admin.bonus_wrong_name'), 'ar.*' => __('admin.bonus_wrong_name'), 'from.*' => __('admin.vehicle_wrong_from'), 'to.*' => __('admin.vehicle_wrong_to'), 'extra.*' => __('admin.vehicle_wrong_extra')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        // Two vehicles may meet at a distance, not share one.
        if ($other = DMVehicle::where('id', '!=', $vehicle->id ?? 0)->where('starting_coverage_area', '<', $said['to'])->where('maximum_coverage_area', '>', $said['from'])->first()) {
            return self::wrong(__('admin.vehicle_wrong_shared', ['name' => $other->type, 'from' => (float) $other->starting_coverage_area, 'to' => (float) $other->maximum_coverage_area]), 'from');
        }
        DB::transaction(function () use ($vehicle, $said) {
            $vehicle->fill(['starting_coverage_area' => $said['from'], 'maximum_coverage_area' => $said['to'], 'extra_charges' => $said['extra'] ?? 0]);
            $vehicle->type = ($said['en'] ?? '') ?: $said['ar'];
            $vehicle->save();
            StoreWords::write($vehicle, 'type', ['en' => $said['en'] ?? '', 'ar' => $said['ar'] ?? '']);
            $vehicle->save();
        });

        return response()->json(['message' => __('admin.vehicle_saved')]);
    }

    public function turnVehicle(Request $request, $vehicle): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        DMVehicle::findOrFail($vehicle)->update(['status' => (int) $on]);

        return response()->json(['message' => __($on ? 'admin.vehicle_on' : 'admin.vehicle_off')]);
    }

    public function dropVehicle($vehicle): JsonResponse
    {
        $vehicle = DMVehicle::findOrFail($vehicle);
        $many = self::riding()->where('vehicle_id', $vehicle->id)->count();
        if ($many) {
            return self::wrong(trans_choice('admin.vehicle_used', $many, ['count' => $many]));
        }
        DB::transaction(function () use ($vehicle) {
            DB::table('translations')->where('translationable_type', DMVehicle::class)->where('translationable_id', $vehicle->id)->delete();
            $vehicle->delete();
        });

        return response()->json(['message' => __('admin.vehicle_gone')]);
    }

    private static function wrong(string $message, ?string $field = null): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
