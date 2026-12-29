<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\AdminPanel\SpotsDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\PlacesToVisit\Entities\Place;
use Modules\PlacesToVisit\Entities\PlaceCategory;
use Modules\PlacesToVisit\Entities\PlacePrize;
use Modules\PlacesToVisit\Entities\PlaceSubmission;
use Modules\PlacesToVisit\Entities\PlaceWinner;
use Modules\PlacesToVisit\Entities\PlaceZone;
use Modules\PlacesToVisit\Entities\Scopes\SurfaceScope;
use Modules\PlacesToVisit\Services\PlaceXpService;

/** The places of Waddy Spots, their pictures, and the kinds and areas they are in (AD-7). */
class SpotPlaceController extends Controller
{
    /** Pictures beside the logo and the cover. */
    private const PICTURES = 10;

    public function index(Request $request)
    {
        $with = [
            'show' => in_array($request->query('show'), ['on', 'off'], true) ? $request->query('show') : 'all',
            'kind' => ctype_digit((string) $request->query('kind')) ? (int) $request->query('kind') : null, 'area' => ctype_digit((string) $request->query('area')) ? (int) $request->query('area') : null,
            'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '',
        ];

        return view('admin-views.grow.spot-places', ['with' => $with, 'places' => SpotsDesk::filtered($with)->orderByDesc('places.id')->paginate(SpotsDesk::PER_PAGE)->withQueryString(), 'kinds' => SpotsDesk::kinds(), 'areas' => SpotsDesk::areas()]);
    }

    /** A new place, empty or from what a customer sent in. */
    public function create(Request $request)
    {
        $idea = ctype_digit((string) $request->query('idea')) ? PlaceSubmission::with('user')->pending()->find($request->query('idea')) : null;

        return view('admin-views.grow.spot-place', ['place' => null, 'idea' => $idea, 'kinds' => SpotsDesk::kinds(), 'areas' => SpotsDesk::areas()]);
    }

    public function show($place)
    {
        $place = self::found($place, ['translations', 'images', 'category']);

        return view('admin-views.grow.spot-place', [
            'place' => $place, 'idea' => null, 'kinds' => SpotsDesk::kinds(), 'areas' => SpotsDesk::areas(), 'kept' => SpotsDesk::kept($place),
            'numbers' => ['week' => (int) $place->votes_count, 'votes' => $place->votes()->count(), 'rating' => $place->votes_avg_rating, 'reviews' => $place->reviews()->count(), 'wins' => PlaceWinner::where('place_id', $place->id)->whereNull('zone_id')->count(), 'open' => PlacePrize::where('place_id', $place->id)->active()->count()],
        ]);
    }

    public function save(Request $request, $place = null): JsonResponse
    {
        $place = $place ? self::found($place) : new Place(['is_active' => true, 'is_featured' => false, 'redeem_token' => Str::random(32)]);
        $said = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $request->all());
        if (!empty($said['website']) && is_string($said['website']) && !preg_match('#^https?://#i', $said['website'])) {
            $said['website'] = "https://$said[website]"; // typed as people say it
        }
        $validator = Validator::make($said, [
            'name_en' => 'required_without:name_ar|nullable|string|max:200', 'name_ar' => 'nullable|string|max:200', 'text_en' => 'nullable|string|max:2000', 'text_ar' => 'nullable|string|max:2000',
            'kind' => 'required|integer|in:' . SpotsDesk::kinds()->pluck('id')->implode(','), 'area' => 'nullable|integer|in:' . SpotsDesk::areas()->pluck('id')->implode(','),
            'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180', 'address' => 'nullable|string|max:500', 'phone' => 'nullable|string|max:30|regex:/^[\d\s+()\-]+$/',
            'website' => 'nullable|url:http,https|max:255', 'instagram' => 'nullable|string|max:255', 'cap' => 'nullable|numeric|min:1|max:10000', 'idea' => 'nullable|integer',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048', 'cover_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], ['name_en.*' => __('admin.bonus_wrong_name'), 'name_ar.*' => __('admin.bonus_wrong_name'), 'text_en.*' => __('admin.sp_wrong_text'), 'text_ar.*' => __('admin.sp_wrong_text'), 'kind.*' => __('admin.sp_wrong_kind'), 'area.*' => __('admin.sp_wrong_area'),
            'latitude.*' => __('admin.sp_wrong_map'), 'longitude.*' => __('admin.sp_wrong_map'), 'address.*' => __('admin.sp_wrong_address'), 'phone.*' => __('admin.sp_wrong_phone'), 'website.*' => __('admin.sp_wrong_website'), 'instagram.*' => __('admin.sp_wrong_instagram'), 'cap.*' => __('admin.sp_wrong_cap'), '*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $new = !$place->exists;
        $before = [];

        $done = DB::transaction(function () use ($request, $place, $said, $new, &$before) {
            $idea = null;
            if ($new && !empty($said['idea'])) {
                $idea = PlaceSubmission::with('user')->pending()->lockForUpdate()->find($said['idea']);
                if (!$idea) {
                    return false; // somebody else answered it meanwhile
                }
            }
            $place->fill(['category_id' => $said['kind'], 'zone_id' => ($said['area'] ?? 0) ?: null, 'latitude' => $said['latitude'], 'longitude' => $said['longitude'], 'address' => ($said['address'] ?? '') ?: null, 'phone' => ($said['phone'] ?? '') ?: null,
                'website' => ($said['website'] ?? '') ?: null, 'instagram' => ($said['instagram'] ?? '') ?: null, 'prize_value_cap' => ($said['cap'] ?? 0) ?: null]);
            foreach (['image', 'cover_image'] as $picture) {
                if ($request->hasFile($picture)) {
                    $before[] = $place->{"raw_$picture"};
                    $place->$picture = Helpers::upload('places/', 'png', $request->file($picture));
                }
            }
            if ($idea?->image && !$request->hasFile('image')) {
                $place->image = SpotsDesk::copied($idea->image);
            }
            $place->save();
            SpotsDesk::write($place, ['en' => $said['name_en'] ?? '', 'ar' => $said['name_ar'] ?? ''], ['en' => $said['text_en'] ?? '', 'ar' => $said['text_ar'] ?? '']);
            $idea?->update(['status' => 'approved', 'approved_place_id' => $place->id]);
            if ($idea?->user) {
                PlaceXpService::awardSubmissionApprovedXp($idea->user, $idea->id);
            }

            return true;
        });
        if (!$done) {
            return self::wrong(__('admin.sp_idea_answered'), 'idea');
        }
        foreach (array_filter($before) as $file) {
            Helpers::check_and_delete('places/', $file);
        }
        SpotsDesk::refresh();

        return response()->json(['message' => __($new ? 'admin.sp_place_added' : 'admin.sp_place_saved')] + ($new ? ['to' => route('admin.grow.spots.place', $place->id)] : []));
    }

    public function turn(Request $request, $place): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        self::found($place)->update(['is_active' => $on]);
        SpotsDesk::refresh();

        return response()->json(['message' => __($on ? 'admin.sp_place_on' : 'admin.sp_place_off')]);
    }

    /** Votes, winners and vouchers would go with it, so only a place that never raced goes. */
    public function drop($place): JsonResponse
    {
        $place = self::found($place, ['images']);
        if (SpotsDesk::kept($place)) {
            return self::wrong(__('admin.sp_place_kept'), 'place');
        }
        $files = [$place->raw_image, $place->raw_cover_image, ...$place->images->map(fn ($picture) => $picture->getRawOriginal('image'))];
        $place->delete();
        foreach (array_filter($files) as $file) {
            Helpers::check_and_delete('places/', $file);
        }
        SpotsDesk::refresh();

        return response()->json(['message' => __('admin.sp_place_gone'), 'to' => route('admin.grow.spots.places')]);
    }

    /** The page the place's cashier opens: whoever has the old address cannot use it any more. */
    public function link($place): JsonResponse
    {
        self::found($place)->update(['redeem_token' => Str::random(32)]);

        return response()->json(['message' => __('admin.sp_link_new')]);
    }

    public function addPicture(Request $request, $place): JsonResponse
    {
        $place = self::found($place);
        $validator = Validator::make($request->all(), ['picture' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048'], ['*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), 'picture');
        }
        if ($place->images()->count() >= self::PICTURES) {
            return self::wrong(__('admin.sp_pictures_full', ['count' => self::PICTURES]), 'picture');
        }
        $place->images()->create(['image' => Helpers::upload('places/', 'png', $request->file('picture')), 'sort_order' => (int) $place->images()->max('sort_order') + 1, 'is_primary' => false]);

        return response()->json(['message' => __('admin.sp_picture_added')]);
    }

    public function dropPicture($place, $picture): JsonResponse
    {
        $picture = self::found($place)->images()->findOrFail($picture);
        $file = $picture->getRawOriginal('image');
        $picture->delete();
        Helpers::check_and_delete('places/', $file);

        return response()->json(['message' => __('admin.sp_picture_gone')]);
    }

    // ----------------------------------------------------------- kinds and areas

    public function lists()
    {
        $count = fn (string $by) => SpotsDesk::places()->selectRaw("$by as part, count(*) as many")->groupBy($by)->pluck('many', 'part');

        return view('admin-views.grow.spot-lists', ['kinds' => SpotsDesk::kinds(), 'areas' => SpotsDesk::areas(), 'inKind' => $count('category_id'), 'inArea' => $count('zone_id')]);
    }

    /** $list is kinds or areas. */
    public function saveRow(Request $request, string $list, $row = null): JsonResponse
    {
        $row = $row ? self::row($list, $row) : self::blank($list);
        $validator = Validator::make($request->all(), ['name_en' => 'required_without:name_ar|nullable|string|max:100', 'name_ar' => 'nullable|string|max:100', 'place_in_line' => 'nullable|integer|min:0|max:1000'], ['place_in_line.*' => __('admin.sp_wrong_line'), '*' => __('admin.bonus_wrong_name')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $english = trim($said['name_en'] ?? '') ?: trim($said['name_ar']);
        $arabic = trim($said['name_ar'] ?? '') ?: null;
        if ($list === 'kinds') {
            $row->fill(['name' => $english, 'name_ar' => $arabic, 'priority' => (int) ($said['place_in_line'] ?? 0)]);
        } else {
            $row->fill(['name' => $row->name ?: $english, 'display_name' => $english, 'display_name_ar' => $arabic, 'name_ar' => $arabic]);
        }
        $row->save();
        SpotsDesk::refresh();

        return response()->json(['message' => __('admin.sp_row_saved')]);
    }

    public function turnRow(Request $request, string $list, $row): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        self::row($list, $row)->update(['is_active' => $on]);
        SpotsDesk::refresh();

        return response()->json(['message' => __($on ? 'admin.sp_row_on' : 'admin.sp_row_off')]);
    }

    /** Deleting a kind deletes its places with their votes, so only an empty one goes. */
    public function dropRow(string $list, $row): JsonResponse
    {
        $row = self::row($list, $row);
        $many = Place::withoutGlobalScope(SurfaceScope::class)->where($list === 'kinds' ? 'category_id' : 'zone_id', $row->id)->count();
        if ($many || ($list === 'areas' && PlaceWinner::where('zone_id', $row->id)->exists())) {
            return self::wrong($many ? trans_choice('admin.sp_row_used', $many, ['count' => number_format($many)]) : __('admin.sp_area_won'), 'row');
        }
        $row->delete();
        SpotsDesk::refresh();

        return response()->json(['message' => __('admin.sp_row_gone')]);
    }

    private static function row(string $list, $row): PlaceCategory|PlaceZone
    {
        return $list === 'kinds' ? PlaceCategory::where('surface', SurfaceScope::SPOTS)->findOrFail($row) : PlaceZone::findOrFail($row);
    }

    private static function blank(string $list): PlaceCategory|PlaceZone
    {
        return $list === 'kinds' ? new PlaceCategory(['surface' => SurfaceScope::SPOTS, 'is_active' => true]) : new PlaceZone(['is_active' => true]);
    }

    private static function found($place, array $with = []): Place
    {
        return SpotsDesk::places()->with($with)->withCurrentPeriodStats()->findOrFail($place);
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
