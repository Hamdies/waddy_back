<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderCancelReason;
use App\Services\OrderItemIssueService;
use App\Services\StoreFind;
use App\Services\StoreMenuService;
use App\Services\StoreNews;
use App\Services\StoreOrderBoard;
use App\Services\StoreOrderStep;
use App\Services\StoreRealtime;
use App\Support\StoreOwned;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The live board: the store's running orders, moved on with one button (RD-1). */
class OrderBoardController extends Controller
{
    /** Names of the actions the board sends, and the status each one sets. */
    private const STEPS = ['ready' => 'handover', 'done' => 'delivered', 'cancel' => 'canceled'];

    public function index()
    {
        return view('vendor-views.order.board', ['columns' => StoreOrderBoard::COLUMNS]);
    }

    /** Asked for every 10 seconds, and whenever the live connection says that something changed. */
    public function data(Request $request): JsonResponse
    {
        $store = Helpers::get_store_data();
        $orders = StoreOrderBoard::current($store)->with(self::shown())->orderBy('schedule_at')->orderBy('id')->get();
        $unseen = StoreOrderBoard::unseen($store, $orders);
        $needsCode = StoreOrderStep::needsCode();
        $cards = $orders->map(function (Order $order) use ($store, $unseen, $needsCode) {
            $card = StoreOrderBoard::present($order->setRelation('store', $store), $store);
            $html = view('vendor-views.order.partials._card', [
                'o' => $card, 'unseen' => $unseen->contains($order->id),
                'minutes' => $card['next'] === 'accept' ? StoreOrderBoard::minutes($order, $store) : null,
                'ask' => $card['next'] === 'done' && ($needsCode || $card['cash']),
            ])->render();

            return ['id' => $order->id, 'column' => $card['column'], 'due' => $card['due'] ?? $card['since'], 'hash' => md5($html), 'html' => $html];
        });

        return response()->json([
            'data' => ['new_pending_order' => $unseen->count(), 'new_confirmed_order' => 0, 'order_type' => 'store_order'],
            'now' => now()->timestamp,
            'cards' => $cards,
            'forgotten' => StoreOrderBoard::forgotten($store)->count(),
        ] + StoreNews::answer($store, $unseen, $request->has('news') ? (string) $request->query('news') : null, fn (string $module) => (bool) Helpers::employee_module_permission_check($module)));
    }

    /** One order at the side of the board. */
    public function show($id)
    {
        return view('vendor-views.order.partials._panel', $this->one($id));
    }

    /** The whole page of one order, running or long over (RD-7). */
    public function details($id)
    {
        if (!Order::withoutGlobalScopes()->where('store_id', Helpers::get_store_id())->where('id', $id)->exists()) {
            return to_route('vendor.order.list', 'all')->with('panel_said', __('panel.order_none'));
        }
        $data = $this->one($id);
        $order = $data['order'];
        $beside = fn (string $than, string $sort) => Order::withoutGlobalScopes()->where('store_id', $order->store_id)->StoreOrder()->NotDigitalOrder()->where('id', $than, $id)->orderBy('id', $sort)->value('id');
        $place = $data['o']['address'];
        $seenAt = $order->delivery_man && $data['o']['column'] === 'way' ? $order->dm_last_location : null;
        $map = fn ($at) => filled($at['latitude'] ?? null) && filled($at['longitude'] ?? null) ? 'https://www.google.com/maps?q=' . (float) $at['latitude'] . ',' . (float) $at['longitude'] : null;

        return view('vendor-views.order.details', $data + [
            'before' => $beside('<', 'desc'), 'after' => $beside('>', 'asc'),
            'state' => StoreFind::STATES[$order->order_status] ?? null,
            'photos' => Item::withoutGlobalScopes()->with('storage')->whereIn('id', array_filter(array_column($data['o']['lines'], 'item')))->get()->reject(fn ($item) => in_array((string) $item->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true))->mapWithKeys(fn ($item) => [$item->id => $item->image_full_url]),
            'steps' => array_filter(['placed' => $order->created_at] + $order->only(['confirmed', 'processing', 'handover', 'picked_up', 'delivered', 'canceled', 'refunded'])),
            'map' => $data['o']['pickup'] ? null : $map($place), 'riderMap' => $seenAt ? $map($seenAt) : null,
            'mayProve' => (bool) $order->store->sub_self_delivery,
            'canItems' => Helpers::employee_module_permission_check('item'),
        ]);
    }

    /** What the side panel and the page share. Opening an order is a reaction, so its sound stops. */
    private function one($id): array
    {
        $store = Helpers::get_store_data();
        $order = StoreOwned::inPanel(Order::with(self::shown()), $id)->setRelation('store', $store);
        StoreOrderBoard::seen([$order->id]);
        $o = StoreOrderBoard::present($order, $store);

        return [
            'o' => $o,
            'order' => $order,
            'minutes' => $o['next'] === 'accept' ? StoreOrderBoard::minutes($order, $store) : null,
            'bill' => StoreOrderBoard::bill($order, $o['lines']),
            'visits' => $order->is_guest ? null : Order::withoutGlobalScopes()->where('store_id', $store->id)->where('user_id', $order->user_id)->where('order_status', 'delivered')->count(),
            'needsCode' => StoreOrderStep::needsCode(),
            'reasons' => $o['cancel'] ? OrderCancelReason::where('status', 1)->where('user_type', 'store')->pluck('reason') : [],
            'canAskAboutItems' => in_array($order->order_status, OrderItemIssueService::OPEN_STATUSES, true),
        ];
    }

    public function step(Request $request, $id): JsonResponse
    {
        $input = $request->validate([
            'step' => 'required|in:accept,later,ready,done,cancel',
            'minutes' => 'nullable|integer|min:1|max:' . StoreOrderStep::MAX_MINUTES,
            'otp' => 'nullable|string|max:20',
            'reason' => 'required_if:step,cancel|nullable|string|max:255',
        ]);
        $store = Helpers::get_store_data();
        $order = StoreOwned::inPanel(Order::class, $id);
        $error = in_array($input['step'], ['accept', 'later'], true)
            ? StoreOrderStep::accept($order, $store, $input['minutes'] ?? null)
            : StoreOrderStep::move($order, $store, self::STEPS[$input['step']], $input);
        if ($error) {
            return response()->json(['message' => __($error)], 422);
        }

        return response()->json(['message' => __('panel.did_' . $input['step'], ['id' => $order->id, 'min' => $order->processing_time ?? ''])]);
    }

    /** An item ran out: the customer is asked whether to go on without it. */
    public function item($id, $detail): JsonResponse
    {
        $order = StoreOwned::inPanel(Order::class, $id);
        $error = OrderItemIssueService::report($order, $order->details()->findOrFail($detail));

        return $error ? response()->json(['message' => __('panel.no_changed')], 422) : response()->json(['message' => __('panel.did_ask')]);
    }

    /** Someone pressed "I saw them": the sound stops for these orders. */
    public function seen(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => 'required|array|max:300', 'ids.*' => 'integer'])['ids'];
        StoreOrderBoard::seen(Order::withoutGlobalScopes()->where('store_id', Helpers::get_store_id())->whereIn('id', $ids)->pluck('id')->all());

        return response()->json(['message' => '']);
    }

    public function receipt($id)
    {
        $store = Helpers::get_store_data();
        $order = StoreOwned::inPanel(Order::with(self::shown()), $id)->setRelation('store', $store);
        $o = StoreOrderBoard::present($order, $store);

        return view('vendor-views.order.receipt', ['o' => $o, 'order' => $order, 'store' => $store, 'bill' => StoreOrderBoard::bill($order, $o['lines'])]);
    }

    /** Lets a signed-in dashboard listen to the live channel of its own store, and to no other. */
    public function live(Request $request): JsonResponse
    {
        $auth = StoreRealtime::authorize((int) Helpers::get_store_id(), (string) $request['socket_id'], (string) $request['channel_name']);

        return $auth ? response()->json(['auth' => $auth]) : response()->json(['message' => 'Forbidden'], 403);
    }

    private static function shown(): array
    {
        return ['details', 'payments', 'customer' => fn ($query) => $query->withoutGlobalScopes(), 'delivery_man' => fn ($query) => $query->withoutGlobalScopes()];
    }
}
