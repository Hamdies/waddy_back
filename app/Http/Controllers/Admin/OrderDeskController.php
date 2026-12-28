<?php

namespace App\Http\Controllers\Admin;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\CardRefund;
use App\Models\Item;
use App\Models\Order;
use App\Models\OrderCancelReason;
use App\Models\Refund;
use App\Models\Store;
use App\Scopes\ZoneScope;
use App\Services\AdminPanel\ClassicAction;
use App\Services\AdminPanel\LiveOps;
use App\Services\AdminPanel\OrderBoard;
use App\Services\AdminPanel\OrderSteps;
use App\Services\AdminPanel\Scope;
use App\Services\NoonRefundService;
use App\Services\OrderComplaintService;
use App\Services\StoreBusyService;
use App\Services\StoreFind;
use App\Services\StoreMenuService;
use App\Services\StoreOrderBoard;
use App\Support\AdminAccess;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Orders in the admin (AD-2): the live board, one order, refunds and complaints, bank transfers. */
class OrderDeskController extends Controller
{
    private const PER_PAGE = 30;

    /** How long Waddy closes a store that does not answer. */
    private const PAUSE_MINUTES = 30;

    // ---------------------------------------------------------------- board

    public function board()
    {
        return view('admin-views.orders.board', [
            'kinds' => self::kinds(),
            'zones' => LiveOps::outlines(),
        ]);
    }

    /** Asked for every few seconds. */
    public function data(): JsonResponse
    {
        $now = now();
        $orders = OrderBoard::orders();
        $cards = $orders->map(function (Order $order) use ($now) {
            $card = OrderBoard::card($order, $now);
            $html = view('admin-views.orders._card', ['o' => $card])->render();

            return ['id' => $order->id, 'column' => $card['column'], 'kind' => $card['kind'], 'help' => $card['help'], 'urgent' => $card['urgent'], 'hash' => md5($html), 'html' => $html];
        });

        return response()->json([
            'cards' => $cards->values(),
            'map' => OrderBoard::map($orders, $cards->where('help', true)->pluck('id')->all()),
            'tips' => view('admin-views.orders._tips', ['tips' => OrderBoard::suggestions($orders)])->render(),
            'later' => ($later = OrderBoard::later()->count()) ? __('admin.later_count', ['count' => $later]) : null,
        ]);
    }

    /** One order at the side of the board or a list. */
    public function panel($id)
    {
        return view('admin-views.orders._panel', $this->one($id));
    }

    /** One order on a page of its own. */
    public function show($id)
    {
        if (!Order::StoreOrder()->whereKey($id)->exists()) {
            return to_route('admin.panel.section', 'orders')->with('panel_said', __('admin.order_none'));
        }
        $data = $this->one($id);
        $order = $data['order'];
        $beside = fn (string $than, string $sort) => Order::StoreOrder()->where('id', $than, $id)->orderBy('id', $sort)->value('id');

        return view('admin-views.orders.show', $data + [
            'before' => $beside('<', 'desc'), 'after' => $beside('>', 'asc'),
            'photos' => Item::withoutGlobalScopes()->with('storage')->whereIn('id', array_filter(array_column($data['o']['lines'], 'item')))->get()
                ->reject(fn ($item) => in_array((string) $item->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true))->mapWithKeys(fn ($item) => [$item->id => $item->image_full_url]),
            'mayEdit' => $data['may'] && in_array($order->order_status, ['pending', 'confirmed', 'accepted', 'processing'], true) && $order->payment_method === 'cash_on_delivery'
                && !$order->prescription_order && !$order->details->contains(fn ($detail) => $detail->item_campaign_id)
                && $order->payments->isEmpty() && $order->ref_bonus_amount == 0 && $order->flash_admin_discount_amount == 0 && AdminAccess::can('admin.order.edit'),
        ]);
    }

    public function receipt($id)
    {
        ['order' => $order, 'o' => $o, 'bill' => $bill] = $this->one($id);

        return view('vendor-views.order.receipt', ['order' => $order, 'o' => $o, 'store' => $order->store, 'bill' => $bill]);
    }

    /** What the side panel and the page share. */
    private function one($id): array
    {
        $order = Order::StoreOrder()->with(['details', 'payments', 'offline_payments', 'transaction', 'customer' => fn ($q) => $q->withoutGlobalScopes(),
            'store' => fn ($q) => $q->withoutGlobalScopes(), 'zone' => fn ($q) => $q->withoutGlobalScope(ZoneScope::class), 'delivery_man' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($id);
        abort_unless($order->store, 404);
        $o = StoreOrderBoard::present($order, $order->store);
        $card = OrderBoard::card($order);
        $may = (bool) Helpers::module_permission_check('order');
        $running = $o['column'] !== null;
        $riders = $may && $running && $order->order_type === 'delivery' && !$order->store->sub_self_delivery && $order->order_status !== 'picked_up' ? OrderBoard::riders($order) : null;
        $complaint = Refund::where('order_id', $order->id)->latest('id')->first();

        return [
            'order' => $order, 'o' => $o, 'card' => $card, 'may' => $may, 'running' => $running, 'riders' => $riders,
            'state' => StoreFind::STATES[$order->order_status] ?? null,
            'next' => $running ? OrderBoard::next($order) : null,
            'hint' => $may ? OrderBoard::hint($order, $card, $riders) : null,
            'riderNews' => $card['needs_rider'] && $running ? OrderBoard::riderNews($order) : null,
            'bill' => StoreOrderBoard::bill($order, $o['lines']),
            'history' => OrderBoard::history($order),
            'reasons' => $running ? OrderCancelReason::where('status', 1)->where('user_type', 'admin')->pluck('reason') : [],
            'refundable' => $may ? OrderSteps::refundable($order) : null,
            'complaint' => $complaint ? OrderComplaintService::present($complaint) + ['method' => $complaint->refund_method, 'pays' => self::whoPays($order, $complaint)] : null,
            'asked' => $order->order_status === 'refund_requested',
            'cardRefund' => NoonRefundService::latestFor($order),
            'transfer' => self::transferOf($order),
            'visits' => $order->is_guest ? null : Order::withoutGlobalScopes()->where('user_id', $order->user_id)->where('is_guest', 0)->where('order_status', 'delivered')->where('id', '<>', $order->id)->count(),
        ];
    }

    /** How a refund is shared between the store and Waddy, as OrderComplaintService will book it. */
    private static function whoPays(Order $order, Refund $refund): ?array
    {
        if ($refund->store_amount !== null) {
            return ['store' => (float) $refund->store_amount, 'waddy' => $refund->admin_amount === null ? null : (float) $refund->admin_amount];
        }
        if (!$order->transaction || $refund->refund_status !== 'pending') {
            return null;
        }
        $share = OrderComplaintService::isPartial($refund, $order) ? min(1, $refund->refund_amount / max(.01, OrderComplaintService::itemsPaid($order))) : 1;
        $store = min((float) $refund->refund_amount, round($order->transaction->store_amount * $share, 2));

        return ['store' => $store, 'waddy' => round($refund->refund_amount - $store, 2)];
    }

    /** What the customer wrote about a bank transfer. */
    private static function transferOf(Order $order): ?array
    {
        $sent = $order->offline_payments;
        if (!$sent) {
            return null;
        }
        $info = json_decode($sent->payment_info ?? '', true) ?: [];

        return ['status' => $sent->status, 'method' => $info['method_name'] ?? null, 'note' => $sent->note, 'customer_note' => $sent->customer_note,
            'fields' => array_filter(array_diff_key($info, ['method_name' => 1, 'method_id' => 1]), 'is_scalar')];
    }

    // -------------------------------------------------------------- actions

    public function step(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'step' => 'required|in:accept,later,ready,picked,done,cancel,set',
            'reason' => 'required_if:step,cancel|nullable|string|max:255', 'to' => ['required_if:step,set', 'nullable', Rule::in(OrderSteps::BY_HAND)]]);

        return self::answer(match ($in['step']) {
            'cancel' => OrderSteps::cancel((int) $id, $in['reason'], $in['seen']),
            'set' => OrderSteps::byHand((int) $id, $in['to'], $in['seen']),
            default => OrderSteps::step((int) $id, $in['step'], $in['seen']),
        });
    }

    public function give(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'rider' => 'required|integer']);

        return self::answer(OrderSteps::give((int) $id, (int) $in['rider'], $in['seen']));
    }

    public function refund(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'what' => 'required|in:all,items,delivery', 'items' => 'required_if:what,items|array|max:200',
            'items.*.id' => 'required|integer', 'items.*.quantity' => 'required|integer|min:1', 'to' => 'required|in:wallet,card', 'amount' => 'required|numeric|min:0.01', 'reason' => 'required|string|max:255']);

        return self::answer(OrderSteps::refund((int) $id, $in, $in['seen']));
    }

    public function decide(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'yes' => 'required|boolean', 'note' => 'nullable|string|max:1000']);

        return self::answer(OrderSteps::decide((int) $id, (bool) $in['yes'], $in['note'] ?? null, $in['seen']));
    }

    public function card(Request $request, $id): JsonResponse
    {
        return self::answer(OrderSteps::card((int) $id, $request->validate(['how' => 'required|in:again,wallet'])['how'] === 'again'));
    }

    public function transfer(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'verdict' => 'required|in:yes,cash,no', 'note' => 'nullable|string|max:255']);

        return self::answer(OrderSteps::transfer((int) $id, $in['verdict'], $in['note'] ?? null, $in['seen']));
    }

    public function address(Request $request, $id): JsonResponse
    {
        $in = $request->validate(['seen' => 'required|string|max:40', 'contact_person_name' => 'required|string|max:100', 'contact_person_number' => 'required|string|max:30',
            'address' => 'nullable|string|max:300', 'road' => 'nullable|string|max:100', 'house' => 'nullable|string|max:100', 'floor' => 'nullable|string|max:100']);

        return self::answer(OrderSteps::address((int) $id, array_map('strval', array_diff_key($in, ['seen' => 1])), $in['seen']));
    }

    public function reference(Request $request, $id): JsonResponse
    {
        return self::answer(OrderSteps::reference((int) $id, $request->validate(['reference' => 'required|string|max:30'])['reference']));
    }

    public function proof(Request $request, $id): JsonResponse
    {
        $request->validate(['order_proof' => 'required|array|max:5', 'order_proof.*' => 'image|max:8192']);
        abort_unless(Order::StoreOrder()->whereKey($id)->exists(), 404);

        return self::answer(ClassicAction::run(OrderController::class, 'add_order_proof', [], ['id' => (int) $id]));
    }

    public function removeProof(Request $request, $id): JsonResponse
    {
        return self::answer(OrderSteps::removeProof((int) $id, $request->validate(['name' => 'required|string|max:255'])['name']));
    }

    /** Closes a store that does not answer for a while; it opens by itself. */
    public function pause(Request $request, $id): JsonResponse
    {
        $open = $request->validate(['open' => 'required|boolean'])['open'];
        $store = Store::findOrFail($id); // within the admin's zone
        $open ? StoreBusyService::off($store) : StoreBusyService::pause($store, self::PAUSE_MINUTES);
        if ($open && !$store->active) { // closed by the store itself, not by a pause
            return self::answer(['ok' => false, 'message' => __('admin.store_closed_itself', ['store' => $store->name])]);
        }

        return response()->json(['message' => __($open ? 'admin.done_open' : 'admin.done_pause', ['store' => $store->name, 'min' => self::PAUSE_MINUTES]),
            'undo' => $open ? null : ['url' => route('admin.orders.pause', $store->id), 'body' => ['open' => 1]]]);
    }

    private static function answer(array $said): JsonResponse
    {
        return response()->json(['message' => $said['message']], $said['ok'] ? 200 : 422);
    }

    // ---------------------------------------------------------------- lists

    /** Money the customer wants back: waiting ones first, then what was decided, and card refunds the bank did not take. */
    public function refunds(Request $request)
    {
        $show = in_array($request->query('show'), ['decided', 'cards'], true) ? $request->query('show') : 'waiting';
        $failed = CardRefund::where('status', 'failed')->whereIn('order_id', self::ofKind($request)->select('orders.id'));
        $orders = self::ofKind($request)->with(self::inList())->when($show === 'waiting', fn ($q) => $q->where('order_status', 'refund_requested')->orderByRaw('coalesce(refund_requested, updated_at)'))
            ->when($show === 'decided', fn ($q) => $q->where(fn ($q) => $q->whereIn('order_status', ['refunded', 'refund_request_canceled'])->orWhere(fn ($q) => $q->where('order_status', 'delivered')->whereNotNull('refunded')))
                ->orderByRaw('coalesce(refunded, refund_request_canceled) desc'))
            ->when($show === 'cards', fn ($q) => $q->whereIn('id', (clone $failed)->select('order_id'))->orderByDesc('id'))
            ->paginate(self::PER_PAGE)->withQueryString();
        $complaints = Refund::whereIn('order_id', $orders->pluck('id'))->get()->keyBy('order_id');

        return self::list($request, 'refunds', $orders, function (Order $order) use ($complaints, $show, $failed) {
            $complaint = $complaints[$order->id] ?? null;
            $given = $order->order_status !== 'refund_request_canceled';

            return [
                'when' => $show === 'decided' ? ($given ? $order->refunded : $order->refund_request_canceled) : $order->refund_requested,
                'amount' => $show === 'cards' ? (clone $failed)->where('order_id', $order->id)->value('amount') : ($complaint->refund_amount ?? $order->order_amount - $order->delivery_charge - $order->dm_tips),
                'state' => match ($show) {
                    'waiting' => $complaint?->customer_reason ?: __('admin.refund_no_words'), 'cards' => __('admin.card_failed'), default => __($given ? 'admin.refund_given' : 'admin.refund_refused'),
                },
                'tone' => $show === 'waiting' ? 'soon' : ($show === 'cards' ? 'late' : ($given ? '' : 'quiet')),
            ];
        }, ['waiting' => null, 'decided' => null, 'cards' => $failed->count() ?: false], $show);
    }

    public function transfers(Request $request)
    {
        $show = in_array($request->query('show'), ['denied', 'verified'], true) ? $request->query('show') : 'pending';
        $orders = self::ofKind($request)->with(self::inList() + ['offline_payments'])->whereHas('offline_payments', fn ($q) => $q->where('status', $show))
            ->orderBy('id', $show === 'pending' ? 'asc' : 'desc')->paginate(self::PER_PAGE)->withQueryString();

        return self::list($request, 'transfers', $orders, fn (Order $order) => [
            'when' => $order->created_at, 'amount' => $order->order_amount - ($order->payment_method === 'partial_payment' ? $order->partially_paid_amount : 0),
            'state' => self::transferOf($order)['method'] ?? __('panel.paid_offline_payment'), 'tone' => $show === 'pending' ? 'soon' : ($show === 'denied' ? 'late' : ''),
        ], ['pending' => null, 'denied' => null, 'verified' => null], $show);
    }

    /** Orders that are open but not on the board: forgotten ones, and those for a later time. */
    public function open(Request $request, string $which)
    {
        abort_unless(in_array($which, ['later', 'old'], true), 404);
        $orders = self::ofKind($request, $which === 'later' ? OrderBoard::later() : OrderBoard::forgotten())->with(self::inList())->orderBy('schedule_at')->paginate(self::PER_PAGE)->withQueryString();

        return self::list($request, $which, $orders, fn (Order $order) => [
            'when' => $order->schedule_at, 'amount' => $order->order_amount, 'tone' => $which === 'later' ? '' : 'late',
            'state' => $which === 'later' ? __('panel.state_accepted') : __('panel.state_' . (StoreFind::STATES[$order->order_status] ?? 'new')),
        ]);
    }

    private static function list(Request $request, string $name, $orders, callable $say, array $chips = [], ?string $show = null)
    {
        return view('admin-views.orders.list', [
            'name' => $name, 'kinds' => self::kinds(), 'kind' => Scope::normalize($request->query('kind')), 'chips' => $chips, 'show' => $show, 'orders' => $orders,
            'rows' => collect($orders->items())->map(function (Order $order) use ($say) {
                $row = $say($order);
                $address = json_decode($order->delivery_address ?? '', true) ?: [];

                return ['id' => $order->id, 'store' => $order->store?->name ?? '—', 'customer' => trim("{$order->customer?->f_name} {$order->customer?->l_name}") ?: ($address['contact_person_name'] ?? __('panel.board_guest')),
                    'when' => $row['when'] ? self::ago($row['when']) : '—', 'day' => $row['when'] ? StoreOrderBoard::day($row['when']) : '', 'amount' => StoreOrderBoard::money((float) $row['amount'])] + $row;
            }),
        ]);
    }

    private static function inList(): array
    {
        return ['store' => fn ($q) => $q->withoutGlobalScopes()->with('translations'), 'customer' => fn ($q) => $q->withoutGlobalScopes()];
    }

    private static function ofKind(Request $request, $query = null)
    {
        $ids = Scope::ids(Scope::normalize($request->query('kind')));

        return ($query ?? Order::StoreOrder())->when($ids !== null, fn ($q) => $q->whereIn('orders.module_id', $ids ?: [0]));
    }

    /** Food, Grocery and Pets, when Waddy has them. */
    private static function kinds(): array
    {
        $kinds = array_values(array_intersect(['food', 'grocery', 'pets'], Scope::map()));

        return count($kinds) > 1 ? ['all', ...$kinds] : [];
    }

    private static function ago($time): string
    {
        $time = Carbon::parse($time);

        return $time->isFuture() || $time->lt(now()->subDays(2)) ? StoreOrderBoard::day($time) : $time->setTimezone(AppClock::timezone())->locale(app()->getLocale())->diffForHumans();
    }

    // -------------------------------------------------------- old addresses

    /** Links and bookmarks of the old order lists. */
    public function old(Request $request)
    {
        $status = (string) $request->route('status');
        $name = (string) $request->route()->getName();
        if (str_starts_with($name, 'admin.dispatch.')) {
            return to_route('admin.orders.board');
        }
        if ($name === 'admin.refund.refund_attr') {
            return to_route('admin.orders.refunds', $status === 'requested' ? [] : ['show' => 'decided']);
        }
        if ($name === 'admin.order.offline_verification_list') {
            return to_route('admin.orders.transfers', in_array($status, ['denied', 'verified'], true) ? ['show' => $status] : []);
        }
        if ($status === 'scheduled') {
            return to_route('admin.orders.open', 'later');
        }
        $filter = ['pending' => 'new', 'accepted' => 'preparing', 'processing' => 'preparing', 'item_on_the_way' => 'onway', 'delivered' => 'delivered', 'canceled' => 'cancelled', 'failed' => 'cancelled',
            'refunded' => 'refunded', 'requested' => 'refundreq'][$status] ?? null;

        return $status === 'searching_for_deliverymen' || $status === 'on_going' ? to_route('admin.orders.board') : to_route('admin.panel.section', array_filter(['section' => 'orders', 'status' => $filter]));
    }
}
