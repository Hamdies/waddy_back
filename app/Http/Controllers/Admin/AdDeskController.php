<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\BannerLogic;
use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Advertisement;
use App\Services\AdminPanel\PromoDesk;
use App\Services\AdminPanel\Scope;
use App\Services\AdminPanel\StoreDesk;
use App\Support\StoreWords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/** Ads of stores: what they send Waddy to check, and those Waddy makes for them (AD-7). */
class AdDeskController extends Controller
{
    public const SHOWS = ['waiting', 'running', 'ended'];
    private const FILES = ['store_promotion' => ['cover_image', 'profile_image'], 'video_promotion' => ['video_attachment']];

    public function index(Request $request)
    {
        $counts = array_combine(self::SHOWS, array_map(fn ($show) => PromoDesk::ads($show)->count(), self::SHOWS));
        $show = in_array($request->query('show'), self::SHOWS, true) ? $request->query('show') : ($counts['waiting'] ? 'waiting' : 'running');
        $ads = PromoDesk::ads($show)->with(['translations', 'storage', 'store.zone'])->when($show === 'waiting', fn ($q) => $q->orderBy('id'), fn ($q) => $show === 'running' ? $q->orderByRaw('CASE WHEN priority IS NULL THEN 1 ELSE 0 END')->orderBy('priority')->latest('id') : $q->latest('id'))->paginate(24)->withQueryString();

        return view('admin-views.grow.ads', ['show' => $show, 'counts' => $counts, 'ads' => $ads, 'add' => $request->boolean('add'), 'mine' => Scope::adminZone()]);
    }

    public function save(Request $request, $ad = null): JsonResponse
    {
        $ad = $ad ? PromoDesk::ads()->findOrFail($ad) : new Advertisement;
        $from = !$ad->exists && is_numeric($request->input('again')) ? PromoDesk::ads()->find($request->input('again')) : null; // an old ad used again
        $kind = $request->input('kind') === 'video_promotion' ? 'video_promotion' : 'store_promotion';
        $kept = $ad->exists ? $ad : $from;
        $need = fn (string $file) => $kept?->add_type === $kind && $kept->$file ? 'nullable' : 'required';
        $validator = Validator::make($request->all(), [
            'store' => 'required|integer', 'kind' => 'required|in:store_promotion,video_promotion',
            'cover_image' => ['exclude_unless:kind,store_promotion', $need('cover_image'), 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'], 'profile_image' => ['exclude_unless:kind,store_promotion', $need('profile_image'), 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'video_attachment' => ['exclude_unless:kind,video_promotion', $need('video_attachment'), 'file', 'mimes:mp4,mkv,webm', 'max:5120'],
            'title_en' => 'required_without:title_ar|nullable|string|max:191', 'title_ar' => 'nullable|string|max:191', 'text_en' => 'nullable|string|max:1000', 'text_ar' => 'nullable|string|max:1000',
            'from' => 'required|date_format:Y-m-d', 'until' => 'required|date_format:Y-m-d|after_or_equal:from|after_or_equal:today', 'rating' => 'nullable|boolean', 'review' => 'nullable|boolean', 'place' => 'nullable|integer|min:1|max:999',
        ], ['store.*' => __('admin.word_store_missing'), 'cover_image.*' => __('panel.ad_wrong_pictures'), 'profile_image.*' => __('panel.ad_wrong_pictures'), 'video_attachment.required' => __('panel.ad_wrong_video'), 'video_attachment.*' => __('panel.ad_wrong_big'), 'title_en.*' => __('panel.ad_wrong_title'), 'title_ar.*' => __('panel.ad_wrong_title'),
            'text_en.*' => __('admin.camp_wrong_text'), 'text_ar.*' => __('admin.camp_wrong_text'), 'from.*' => __('panel.offer_wrong_dates'), 'until.*' => __('panel.offer_wrong_dates'), 'place.*' => __('admin.ad_wrong_place')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        if (!$store = StoreDesk::joined()->with('module')->find($said['store'])) {
            return self::wrong(__('admin.word_store_missing'), 'store');
        }
        [$new, $wasWaiting] = [!$ad->exists, $ad->status === 'pending'];
        $old = [];
        DB::transaction(function () use ($request, $ad, $from, $said, $store, $kind, $new, &$old) {
            $ad->forceFill(['store_id' => $store->id, 'module_id' => $store->module_id, 'module_type' => $store->module?->module_type, 'add_type' => $kind, 'start_date' => $said['from'], 'end_date' => $said['until'], 'is_updated' => 0,
                'is_rating_active' => $kind === 'store_promotion' ? (int) ($said['rating'] ?? 0) : 0, 'is_review_active' => $kind === 'store_promotion' ? (int) ($said['review'] ?? 0) : 0,
                // What Waddy saves needs no check; a paused ad stays paused.
                'status' => $ad->status === 'paused' ? 'paused' : 'approved', 'cancellation_note' => null, ...($new ? ['is_paid' => 1, 'created_by_id' => auth('admin')->id(), 'created_by_type' => Admin::class] : [])]);
            foreach (self::FILES as $of => $files) {
                foreach ($files as $file) {
                    $before = $ad->$file;
                    if ($of !== $kind) {
                        $ad->$file = null;
                    } elseif ($request->hasFile($file)) {
                        $ad->$file = Helpers::upload('advertisement/', $request->file($file)->extension(), $request->file($file));
                    } elseif ($from?->$file) {
                        $ad->$file = self::copy($from, $file);
                    }
                    if ($before && $before !== $ad->$file) {
                        $old[] = $before;
                    }
                }
            }
            $ad->title = ($said['title_en'] ?? '') ?: $said['title_ar'];
            $ad->save();
            StoreWords::write($ad, 'title', ['en' => $said['title_en'] ?? '', 'ar' => $said['title_ar'] ?? '']);
            StoreWords::write($ad, 'description', ['en' => $said['text_en'] ?? '', 'ar' => $said['text_ar'] ?? '']);
            $ad->save();
            if (!Scope::adminZone()) { // the order counts for all zones
                PromoDesk::place($ad, isset($said['place']) ? (int) $said['place'] : null);
            }
        });
        array_map(fn ($file) => Helpers::check_and_delete('advertisement/', $file), $old);
        BannerLogic::changed();
        if ($new || $wasWaiting) {
            PromoDesk::tell($store, $new ? 'ad_new' : 'ad_yes', $ad->getRawOriginal('title'), ['type' => 'advertisement', 'advertisement_id' => $ad->id]);
        }

        return response()->json(['message' => __($wasWaiting ? 'admin.ad_said_approved' : 'admin.ad_saved'), 'to' => route('admin.grow.ads', ['show' => 'running'])]);
    }

    /** Yes, no, pause or go on. The store reads why. */
    public function decide(Request $request, $ad): JsonResponse
    {
        $ad = PromoDesk::ads()->with('store')->findOrFail($ad);
        $validator = Validator::make($request->all(), ['status' => 'required|in:approved,denied,paused', 'why' => 'required_if:status,denied|nullable|string|max:500'], ['why.*' => __('admin.ad_wrong_why')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), 'why');
        }
        [$to, $why, $before] = [$request->input('status'), trim((string) $request->input('why')) ?: null, $ad->status];
        // Only what is running can be paused, and only what waits can be refused.
        if ($to === $before || ($to === 'denied' && $before !== 'pending') || ($to === 'paused' && !in_array($before, ['approved', 'running'], true))) {
            return self::wrong(__('admin.ad_changed'), 'status');
        }
        $ad->forceFill(['status' => $to, 'is_updated' => 0, 'pause_note' => $to === 'paused' ? $why : null, 'cancellation_note' => $to === 'denied' ? $why : null])->save();
        BannerLogic::changed();
        $told = ['denied' => 'ad_no', 'paused' => 'ad_paused', 'approved' => $before === 'paused' ? 'ad_resumed' : 'ad_yes'][$to];
        PromoDesk::tell($ad->store, $told, (string) $ad->getRawOriginal('title'), ['type' => 'advertisement', 'advertisement_id' => $ad->id]);

        return response()->json(['message' => __($told === 'ad_resumed' ? 'admin.ad_said_resumed' : "admin.ad_said_$to")]);
    }

    public function paid(Request $request, $ad): JsonResponse
    {
        $paid = (int) $request->validate(['status' => 'required|boolean'])['status'];
        PromoDesk::ads()->findOrFail($ad)->update(['is_paid' => $paid]);

        return response()->json(['message' => __($paid ? 'admin.ad_is_paid' : 'admin.ad_is_unpaid')]);
    }

    public function drop($ad): JsonResponse
    {
        $ad = PromoDesk::ads()->findOrFail($ad);
        $files = array_filter([$ad->cover_image, $ad->profile_image, $ad->video_attachment]);
        DB::transaction(function () use ($ad) {
            PromoDesk::place($ad, null);
            $ad->translations()->delete();
            $ad->delete();
        });
        array_map(fn ($file) => Helpers::check_and_delete('advertisement/', $file), $files);
        BannerLogic::changed();

        return response()->json(['message' => __('panel.ad_deleted')]);
    }

    /** Each ad has files of its own, so deleting one leaves the other whole. */
    private static function copy(Advertisement $from, string $file): string
    {
        $disk = $from->storage->firstWhere('key', $file)?->value ?? 'public';
        $name = now()->toDateString() . '-' . uniqid() . '.' . pathinfo($from->$file, PATHINFO_EXTENSION);
        if ($there = Storage::disk($disk)->get("advertisement/{$from->$file}")) {
            Storage::disk(Helpers::getDisk())->put("advertisement/$name", $there);
        }

        return $name;
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
