<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Zone;
use App\Services\AdminPanel\PromoDesk;
use App\Services\AdminPanel\Scope;
use App\Services\NotificationService;
use App\Traits\NotificationTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Messages to the phones of all customers, stores or riders (AD-7). One that is sent is never sent again by changing it. */
class PushDeskController extends Controller
{
    use NotificationTrait;

    public const WHO = ['customer', 'store', 'deliveryman'];
    private const SAME_MINUTES = 10;

    public function index(Request $request)
    {
        $who = in_array($request->query('who'), self::WHO, true) ? $request->query('who') : null;

        return view('admin-views.grow.push', ['who' => $who, 'notes' => Notification::with('zone')->when($who, fn ($q) => $q->where('tergat', $who))->latest('id')->paginate(30)->withQueryString(), 'counts' => Notification::selectRaw('tergat, COUNT(*) AS many')->groupBy('tergat')->pluck('many', 'tergat'),
            'zones' => Zone::where('status', 1)->orderBy('name')->get(['id', 'name', 'display_name']), 'mine' => Scope::adminZone(), 'phones' => PromoDesk::phones(), 'add' => $request->boolean('add')]);
    }

    public function send(Request $request, NotificationService $service): JsonResponse
    {
        $mine = Scope::adminZone();
        $validator = Validator::make($request->all(), [
            'who' => 'required|in:' . implode(',', self::WHO), 'zone' => [$mine ? 'required' : 'nullable', 'integer', $mine ? "in:$mine" : 'exists:zones,id'], 'title' => 'required|string|max:191', 'text' => 'required|string|max:1000', 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], ['zone.*' => __('admin.offer_wrong_zones'), 'title.*' => __('admin.push_wrong_title'), 'text.*' => __('admin.push_wrong_text'), 'image.*' => __('panel.picture_wrong'), 'who.*' => __('admin.push_wrong_who')]);
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }
        $said = $validator->validated();
        $zone = isset($said['zone']) ? Zone::find($said['zone']) : null;
        // Phones of stores and riders get the name of their zone's channel from the server when they sign in.
        if ($zone && $said['who'] !== 'customer' && !$zone->{$said['who'] === 'store' ? 'store_wise_topic' : 'deliveryman_wise_topic'}) {
            return self::wrong(__('admin.push_no_channel', ['zone' => $zone->display_name ?: $zone->name]), 'zone');
        }
        $row = ['title' => $said['title'], 'description' => $said['text'], 'tergat' => $said['who'], 'zone_id' => $zone?->id];
        if (Notification::where($row)->where('created_at', '>', now()->subMinutes(self::SAME_MINUTES))->exists()) {
            return self::wrong(__('admin.push_same'), 'text');
        }
        $image = $request->hasFile('image') ? Helpers::upload('notification/', 'png', $request->file('image')) : null;
        $note = Notification::create($row + ['image' => $image, 'status' => 1]);
        $topic = $service->getTopic((object) ['tergat' => $said['who'], 'zone' => $zone?->id ?? 'all']);
        $gone = rescue(fn () => self::sendPushNotificationToTopic(['title' => $note->title, 'description' => $note->description, 'image' => $image ? $note->fresh()->image_full_url : ''], $topic, 'push_notification'), false);
        if (!$gone) {
            $note->delete();
            $image && Helpers::check_and_delete('notification/', $image);

            return self::wrong(__('admin.push_failed'), 'text');
        }

        return response()->json(['message' => __('admin.push_sent'), 'to' => route('admin.grow.push')]);
    }

    /** Whether the app still lists it. It does not send anything. */
    public function turn(Request $request, $note): JsonResponse
    {
        $on = (int) $request->validate(['status' => 'required|boolean'])['status'];
        // Its age decides how long the app lists it, so hiding and showing leaves that alone.
        Notification::withoutTimestamps(fn () => self::own($note)->update(['status' => $on]));

        return response()->json(['message' => __($on ? 'admin.push_listed' : 'admin.push_hidden')]);
    }

    public function drop($note): JsonResponse
    {
        $note = self::own($note);
        $note->image && Helpers::check_and_delete('notification/', $note->image);
        $note->delete();

        return response()->json(['message' => __('admin.push_gone')]);
    }

    /** Of a zone: only what went to that zone. */
    private static function own($note): Notification
    {
        $note = Notification::findOrFail($note);
        abort_if(($zone = Scope::adminZone()) && (int) $note->zone_id !== $zone, 403);

        return $note;
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => $field], 422);
    }
}
