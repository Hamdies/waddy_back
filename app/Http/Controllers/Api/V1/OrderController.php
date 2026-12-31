<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Admin;
use App\Models\Order;
use App\Models\DeliveryHistory;
use App\Models\Store;
use App\Models\Refund;
use App\Mail\PlaceOrder;
use App\Mail\RefundRequest;
use App\Models\OrderPayment;
use App\Models\RefundReason;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\CashBackHistory;
use App\Models\OfflinePayments;
use App\Models\AutomatedMessage;
use App\Models\OrderCancelReason;
use Illuminate\Support\Facades\DB;
use App\CentralLogics\ProductLogic;
use App\CentralLogics\OrderLogic;
use App\Models\CardRefund;
use App\Services\NoonRefundService;
use App\Services\OrderComplaintService;
use App\Http\Controllers\Controller;
use App\Models\OfflinePaymentMethod;
use Illuminate\Support\Facades\Mail;
use App\Models\ParcelDeliveryInstruction;
use App\Traits\PlaceNewOrder;
use App\Models\Cart;
use App\Models\Item;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    use PlaceNewOrder;
    public function track_order(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'contact_number' => $request->user ? 'nullable' : 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $user_id = $request?->user?->id;

        if ($request['contact_number'] && (substr($request['contact_number'], 0, 1) !== '+')) {
            $request['contact_number'] = '+' . $request['contact_number'];
        }

        $order = Order::with(['store', 'store.store_sub', 'delivery_man.rating', 'parcel_category', 'refund', 'payments'])->withCount('details')
            ->where('id', $request['order_id'])
            ->when($request->user, function ($query) use ($user_id) {
                return $query->where('user_id', $user_id);
            })
            ->when(!$request->user, function ($query) use ($request) {
                return $query->whereJsonContains('delivery_address->contact_person_number', $request['contact_number']);
            })
            ->Notpos()->first();
        if ($order) {
            $order['store'] = $order['store'] ? Helpers::store_data_formatting($order['store']) : $order['store'];
            $order['delivery_address'] = $order['delivery_address'] ? json_decode($order['delivery_address']) : $order['delivery_address'];
            $order['delivery_man'] = $order['delivery_man'] ? Helpers::deliverymen_data_formatting([$order['delivery_man']]) : $order['delivery_man'];
            $order['refund_cancellation_note'] = $order['refund'] ? $order['refund']['admin_note'] : null;
            $order['refund_customer_note'] = $order['refund'] ? $order['refund']['customer_note'] : null;
            $order['min_delivery_time'] =  $order->store ? (int) explode('-', $order->store?->delivery_time)[0] ?? 0 : 0;
            $order['max_delivery_time'] =  $order->store ? (int) explode('-', $order->store?->delivery_time)[1] ?? 0 : 0;
            $order['offline_payment'] =  isset($order->offline_payments) ? Helpers::offline_payment_formater($order->offline_payments) : null;
            // Refund to card (NP-17): status / pending choice, and whether the
            // refund form may offer "my card".
            $order['card_refund'] = NoonRefundService::present(NoonRefundService::latestFor($order));
            $order['card_refund_eligible'] = $order->order_status === 'delivered' && NoonRefundService::refundRequestEligible($order);
            // OD-2: when the "Report a problem" button goes away; null = no button.
            $order['complaint_until'] = OrderComplaintService::deadline($order)?->toIso8601String();
            $order['complaint'] = OrderComplaintService::present($order->refund);

            unset($order['offline_payments']);
            unset($order['details']);
        } else {
            return response()->json([
                'errors' => [
                    ['code' => 'order', 'message' => translate('messages.not_found')]
                ]
            ], 404);
        }
        return response()->json($order, 200);
    }

    /**
     * Where the rider is, and nothing else: the customer's live map polls this
     * every 10 s while the rider is close, instead of reloading the whole order
     * through track_order (LT-05). Ownership is checked on every call; only the
     * rider's position is cached, briefly, so several phones on one order (or a
     * quick re-open) share one read.
     */
    public function rider_location(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'contact_number' => $request->user ? 'nullable' : 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        if ($request['contact_number'] && (substr($request['contact_number'], 0, 1) !== '+')) {
            $request['contact_number'] = '+' . $request['contact_number'];
        }

        $order = Order::select(['id', 'order_status', 'delivery_man_id'])
            ->where('id', $request['order_id'])
            ->when($request->user, fn ($q) => $q->where('user_id', $request->user->id))
            ->when(!$request->user, fn ($q) => $q->whereJsonContains('delivery_address->contact_person_number', $request['contact_number']))
            ->Notpos()->first();
        if (!$order) {
            return response()->json([
                'errors' => [['code' => 'order', 'message' => translate('messages.not_found')]]
            ], 404);
        }

        $fix = $order->delivery_man_id
            ? \Illuminate\Support\Facades\Cache::remember(
                'rider_loc:' . $order->delivery_man_id,
                5,
                // All columns: heading/speed exist only after the B6 migration.
                fn () => DeliveryHistory::where('delivery_man_id', $order->delivery_man_id)
                    ->latest('id')
                    ->first()
                    ?->only(['latitude', 'longitude', 'heading', 'speed', 'time', 'updated_at'])
            )
            : null;

        $at = $fix ? ($fix['time'] ?? $fix['updated_at'] ?? null) : null;
        $at = $at ? \Carbon\Carbon::parse($at) : null;

        return response()->json([
            'order_id' => $order->id,
            'order_status' => $order->order_status,
            'lat' => $fix['latitude'] ?? null,
            'lng' => $fix['longitude'] ?? null,
            // So the customer's marker can turn with the road; null from
            // rider builds that do not send them.
            'heading' => $fix['heading'] ?? null,
            'speed' => $fix['speed'] ?? null,
            // Age is computed here so a phone with a wrong clock still sees
            // a stale fix as stale.
            'location_age_seconds' => $at ? max(0, now()->getTimestamp() - $at->getTimestamp()) : null,
        ], 200);
    }

    public function get_order_list(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required',
            'offset' => 'required',
            'guest_id' => $request->user ? 'nullable' : 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $paginator = Order::with(['store', 'delivery_man.rating', 'parcel_category', 'refund:order_id,admin_note,customer_note'])->withCount('details')
            ->scopedToRequester($request)
            ->whereIn('order_status', ['delivered', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded', 'failed'])
            ->Notpos()->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);
        // The real XP each order earned, so the app stops presenting an
        // estimate as "earned" (X-23).
        $xpEarned = $request->user
            ? \App\Services\XpService::earnedForOrders(
                $request->user->id,
                collect($paginator->items())->pluck('id')->all()
            )
            : [];
        // Which of these orders the customer has already reviewed, so the
        // Orders tab only asks for a rating once.
        $reviewed = $request->user
            ? DB::table('reviews')
                ->where('user_id', $request->user->id)
                ->whereIn('order_id', collect($paginator->items())->pluck('id')->all())
                ->distinct()
                ->pluck('order_id')
                ->flip()
            : collect();
        $orders = array_map(function ($data) use ($xpEarned, $reviewed) {
            $data['xp_earned'] = $xpEarned[$data['id']] ?? 0;
            $data['is_reviewed'] = $reviewed->has($data['id']);
            $data['delivery_address'] = $data['delivery_address'] ? json_decode($data['delivery_address']) : $data['delivery_address'];
            $data['store'] = $data['store'] ? Helpers::store_data_formatting($data['store']) : $data['store'];
            $data['delivery_man'] = $data['delivery_man'] ? Helpers::deliverymen_data_formatting([$data['delivery_man']]) : $data['delivery_man'];
            $data['refund_cancellation_note'] = $data['refund'] ? $data['refund']['admin_note'] : null;
            $data['refund_customer_note'] = $data['refund'] ? $data['refund']['customer_note'] : null;
            return $data;
        }, $paginator->items());
        $data = [
            'total_size' => $paginator->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'orders' => $orders
        ];
        return response()->json($data, 200);
    }


    public function get_running_orders(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required',
            'offset' => 'required',
            'guest_id' => $request->user ? 'nullable' : 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $paginator = Order::with(['store', 'delivery_man.rating', 'parcel_category'])
            ->scopedToRequester($request)
            ->withCount('details')->whereNotIn('order_status', ['delivered', 'canceled', 'refund_requested', 'refund_request_canceled', 'refunded', 'failed'])->Notpos()->latest()->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $orders = array_map(function ($data) {
            $data['delivery_address'] = $data['delivery_address'] ? json_decode($data['delivery_address']) : $data['delivery_address'];
            $data['store'] = $data['store'] ? Helpers::store_data_formatting($data['store']) : $data['store'];
            $data['delivery_man'] = $data['delivery_man'] ? Helpers::deliverymen_data_formatting([$data['delivery_man']]) : $data['delivery_man'];
            return $data;
        }, $paginator->items());
        $data = [
            'total_size' => $paginator->total(),
            'limit' => $request['limit'],
            'offset' => $request['offset'],
            'orders' => $orders
        ];
        return response()->json($data, 200);
    }

    public function get_order_details(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        // Always scope to the caller. Previously the guest branch applied no
        // owner filter at all, so any order id could be read by anyone.
        $order = Order::with('details', 'offline_payments', 'parcel_category')
            ->scopedToRequester($request)
            ->findOrFail($request->order_id);

        $details = isset($order->details) ? $order->details : null;
        if ($details != null && $details->count() > 0) {
            $details = Helpers::order_details_data_formatting($details);
            $details[0]['is_guest'] = (int)$order->is_guest;
            return response()->json($details, 200);
        } else if ($order->order_type == 'parcel' || $order->prescription_order == 1) {
            $order->delivery_address = json_decode($order->delivery_address, true);
            if ($order->prescription_order && $order->order_attachment) {
                $order->order_attachment = json_decode($order->order_attachment, true);
            }
            return response()->json(($order), 200);
        }

        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('messages.not_found')]
            ]
        ], 404);
    }

    /** XS-4: the customer's answer when an item ran out: remove or cancel. */
    public function respond_unavailable_item(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
            'order_detail_id' => 'required|integer',
            'choice' => 'required|in:remove,cancel',
            'guest_id' => $request->user ? 'nullable' : 'required',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $user_id = $request->user ? $request->user->id : $request['guest_id'];
        $order = Order::where(['user_id' => $user_id, 'id' => $request['order_id']])
            ->when(isset($request->user), fn ($q) => $q->where('is_guest', 0))->Notpos()->first();
        $detail = $order ? \App\Models\OrderDetail::where(['id' => $request['order_detail_id'], 'order_id' => $order->id])->first() : null;
        if (!$order || !$detail) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('messages.not_found')]]], 404);
        }
        $error = \App\Services\OrderItemIssueService::respond($order, $detail, $request['choice']);
        if ($error) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate($error)]]], 403);
        }
        return response()->json(['message' => translate('messages.store_told_your_choice')], 200);
    }

    public function cancel_order(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|max:255',
            'guest_id' => $request->user ? 'nullable' : 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $user_id = $request->user ? $request->user->id : $request['guest_id'];

        $order = Order::where(['user_id' => $user_id, 'id' => $request['order_id']])
            ->when(isset($request->user), function ($query) {
                $query->where('is_guest', 0);
            })->Notpos()->first();

        if (!$order) {
            return response()->json([
                'errors' => [
                    ['code' => 'order', 'message' => translate('messages.not_found')]
                ]
            ], 403);
        } else if ($order->order_status == 'pending' || $order->order_status == 'failed' || $order->order_status == 'canceled') {
            if (config('module.' . $order->module->module_type)['stock']) {
                foreach ($order->details as $detail) {
                    $variant = json_decode($detail['variation'], true);
                    $item = $detail->item;
                    if ($detail->campaign) {
                        $item = $detail->campaign;
                    }
                    ProductLogic::update_stock($item, -$detail->quantity, count($variant) ? $variant[0]['type'] : null)->save();
                }
            }
            // A wallet + card order whose card part never went through still
            // holds the wallet part; give it back (once).
            if ($order->order_status != 'canceled' && $order->payment_status == 'partially_paid') {
                OrderLogic::refund_before_delivered($order);
            }
            $order->order_status = 'canceled';
            $order->canceled = now();
            $order->cancellation_reason = $request->reason;
            $order->canceled_by = 'customer';
            $order->save();
            $order?->store ?   Helpers::increment_order_count($order?->store) : '';

            Helpers::send_order_notification($order);
            return response()->json(['message' => translate('messages.order_canceled_successfully')], 200);
        }
        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('messages.you_can_not_cancel_after_confirm')]
            ]
        ], 403);
    }

    public function refund_request(Request $request)
    {
        if (BusinessSetting::where(['key' => 'refund_active_status'])->first()->value == false) {
            return response()->json([
                'errors' => [
                    ['code' => 'order', 'message' => translate('You can not request for a refund')]
                ]
            ], 403);
        }
        $validator = Validator::make($request->all(), [
            'customer_reason' => 'required|string|max:254',
            'refund_method' => 'nullable|string|max:100',
            'customer_note' => 'nullable|string|max:65535',
            'image' => 'nullable|array|max:3',
            'image.*' => 'image|max:8192',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        $order = Order::where(['user_id' => $request->user->id, 'id' => $request['order_id']])
            ->when(isset($request->user), function ($query) {
                $query->where('is_guest', 0);
            })
            ->Notpos()->first();
        if (!$order) {
            return response()->json([
                'errors' => [
                    ['code' => 'order', 'message' => translate('messages.not_found')]
                ]
            ], 404);
        } else if ($order->order_status == 'delivered' && $order->payment_status == 'paid') {

            // OD-2: inside the admin-set window, once per order.
            if (!OrderComplaintService::deadline($order)) {
                return response()->json([
                    'errors' => [
                        ['code' => 'order', 'message' => translate('messages.complaint_window_closed')]
                    ]
                ], 403);
            }

            // New apps send the wrong or missing items; old ones refund the whole order.
            $quote = null;
            if ($request->filled('items')) {
                $picked = is_array($request->items) ? $request->items : json_decode((string) $request->items, true);
                $quote = OrderComplaintService::quote($order, is_array($picked) ? $picked : []);
                if (is_string($quote)) {
                    return response()->json([
                        'errors' => [
                            ['code' => 'items', 'message' => translate($quote)]
                        ]
                    ], 403);
                }
            }

            if ($request->refund_method === 'card' && !NoonRefundService::refundRequestEligible($order)) {
                return response()->json([
                    'errors' => [
                        ['code' => 'refund_method', 'message' => translate('messages.card_refund_not_available')]
                    ]
                ], 403);
            }

            $id_img_names = [];
            if (!empty($request->file('image'))) {
                foreach ($request->image as $img) {
                    $image = Helpers::upload('refund/', 'png', $img);
                    array_push($id_img_names, ['img' => $image, 'storage' => Helpers::getDisk()]);
                }
                $image = json_encode($id_img_names);
            } else {
                $image = json_encode([]);
            }
            $refund_amount = $quote ? $quote['amount'] : round($order->order_amount - $order->delivery_charge - $order->dm_tips, config('round_up_to_digit'));
            $refund = new Refund();
            $refund->items = $quote ? $quote['items'] : null;
            $refund->order_id = $order->id;
            $refund->user_id = $order->user_id;
            $refund->order_status = $order->order_status;
            $refund->refund_status = 'pending';
            $refund->refund_method = $request->refund_method ?? 'wallet';
            $refund->customer_reason = $request->customer_reason;
            $refund->customer_note = $request->customer_note;
            $refund->refund_amount = $refund_amount;
            $refund->image = $image;

            $order->order_status = 'refund_requested';
            $order->refund_requested = now();
            DB::beginTransaction();
            $refund->save();
            $order->save();
            DB::commit();
            OrderComplaintService::notifyNewComplaint($order, $refund);
            $admin = Admin::where('role_id', 1)->first();
            $mail_status = Helpers::get_mail_status('refund_request_mail_status_admin');
            try {
                if (config('mail.status') && $admin['email'] && $mail_status == '1' && Helpers::getNotificationStatusData('admin', 'order_refund_request', 'mail_status')) {
                    Mail::to($admin['email'])->send(new RefundRequest($order->id));
                }
            } catch (\Exception $exception) {
                info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            }
            return response()->json(['message' => translate('messages.refund_request_placed_successfully')], 200);
        }
        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('Something went wrong')]
            ]
        ], 403);
    }

    /**
     * "Where should we send your refund?" (NP-17). Accepted once, while the
     * card refund is awaiting the customer's choice.
     */
    public function refund_choice(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'method' => 'required|in:wallet,card',
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        if (!$request->user) {
            return response()->json(['errors' => [['code' => 'auth', 'message' => translate('messages.unauthorized')]]], 401);
        }

        $refund = CardRefund::where('order_id', $request['order_id'])
            ->where('user_id', $request->user->id)
            ->latest('id')
            ->first();
        if (!$refund) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('messages.not_found')]]], 404);
        }

        try {
            $done = NoonRefundService::choose($refund, $request['method']);
        } catch (\Throwable $e) {
            info('refund choice failed: ' . $e->getMessage());
            $done = false;
        }
        if (!$done) {
            return response()->json([
                'errors' => [['code' => 'refund_choice', 'message' => translate('messages.refund_choice_already_made')]],
                'card_refund' => NoonRefundService::present($refund->fresh()),
            ], 409);
        }

        return response()->json([
            'message' => translate($request['method'] === 'wallet' ? 'messages.refund_added_to_wallet' : 'messages.refund_on_its_way_to_card'),
            'card_refund' => NoonRefundService::present($refund->fresh()),
        ], 200);
    }

    /** Refunds still waiting for the customer's choice, for the sheet on app open. */
    public function refund_choices(Request $request)
    {
        if (!$request->user) {
            return response()->json([], 200);
        }
        $rows = CardRefund::where('user_id', $request->user->id)
            ->where('status', CardRefund::AWAITING_CHOICE)
            ->where('choice_deadline', '>', now())
            ->orderBy('choice_deadline')
            ->get();

        return response()->json($rows->map(fn ($r) => ['order_id' => $r->order_id] + NoonRefundService::present($r))->values(), 200);
    }

    public function update_payment_method(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'guest_id' => $request->user ? 'nullable' : 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $config = Helpers::get_business_settings('cash_on_delivery');
        if ($config['status'] == 0) {
            return response()->json([
                'errors' => [
                    ['code' => 'cod', 'message' => translate('messages.Cash on delivery order not available at this time')]
                ]
            ], 403);
        }

        $order = Order::scopedToRequester($request)->where('id', $request['order_id'])->Notpos()->first();
        if ($order) {
            if ($order->payment_method != 'partial_payment') {
                Order::where('id', $order->id)->update([
                    'payment_method' => 'cash_on_delivery',
                    'order_status' => 'pending',
                    'pending' => now()
                ]);
            } else {
                Order::where('id', $order->id)->update([
                    'order_status' => 'pending',
                    'pending' => now()
                ]);
                $payment = OrderPayment::where('payment_status', 'unpaid')->where('order_id', $request['order_id'])->first();
                if ($payment) {
                    $payment->payment_method = 'cash_on_delivery';
                }
                $payment->save();
            }

            // Re-read so the notification below sees the values just written.
            $order = $order->fresh();
            \App\Jobs\SendMetaPurchaseEvent::dispatchAfterResponse($order->id);

            $order_mail_status = Helpers::get_mail_status('place_order_mail_status_user');
            $order_verification_mail_status = Helpers::get_mail_status('order_verification_mail_status_user');
            $address = json_decode($order->delivery_address, true);

            try {
                Helpers::send_order_notification($order);

                if ($order->is_guest == 0 && config('mail.status') && $order_mail_status == '1' && $order->customer && Helpers::getNotificationStatusData('customer', 'customer_order_notification', 'mail_status')) {
                    Mail::to($order->customer->email)->send(new PlaceOrder($order->id));
                }
                if ($order->is_guest == 1 && config('mail.status') && $order_mail_status == '1' && isset($address['contact_person_email']) && Helpers::getNotificationStatusData('customer', 'customer_order_notification', 'mail_status')) {
                    Mail::to($address['contact_person_email'])->send(new PlaceOrder($order->id));
                }
            } catch (\Exception $exception) {
                info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            }
            return response()->json(['message' => translate('messages.payment_method_updated_successfully')], 200);
        }
        return response()->json([
            'errors' => [
                ['code' => 'order', 'message' => translate('messages.not_found')]
            ]
        ], 404);
    }

    public function refund_reasons()
    {
        $refund_reasons = RefundReason::where('status', 1)->get();
        return response()->json([
            'refund_reasons' => $refund_reasons
        ], 200);
    }

    public function cancellation_reason(Request $request)
    {
        $limit = $request->query('limit', 25);
        $offset = $request->query('offset', 1);

        $reasons = OrderCancelReason::where('status', 1)->when($request->type, function ($query) use ($request) {
            $query->where('user_type', $request->type);
        })->paginate($limit, ['*'], 'page', $offset);

        $data = [
            'total_size' => $reasons->total(),
            'limit' => $limit,
            'offset' => $offset,
            'data' => $reasons->items()
        ];
        return response()->json($data, 200);
    }

    public function parcel_instructions(Request $request)
    {
        $limit = $request->query('limit', 25);
        $offset = $request->query('offset', 1);

        $instructions = ParcelDeliveryInstruction::where('status', 1)->paginate($limit, ['*'], 'page', $offset);

        $data = [
            'total_size' => $instructions->total(),
            'limit' => $limit,
            'offset' => $offset,
            'data' => $instructions->items()
        ];
        return response()->json($data, 200);
    }

    public function most_tips()
    {
        $data = Order::whereNot('dm_tips', 0)->get()->mode('dm_tips');
        $data = ($data && (count($data) > 0)) ? $data[0] : null;
        return response()->json([
            'most_tips_amount' => $data
        ], 200);
    }

    public function offline_payment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'method_id' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        $config = Helpers::get_mail_status('offline_payment_status');
        if ($config == 0) {
            return response()->json([
                'errors' => [
                    ['code' => 'offline_payment_status', 'message' => translate('messages.offline_payment_for_the_order_not_available_at_this_time')]
                ]
            ], 403);
        }
        // Guest-reachable endpoint: without an owner filter any order could be
        // switched to offline payment by an anonymous caller.
        $order = Order::scopedToRequester($request)->findOrFail($request->order_id);

        $offline_payment_info = [];
        $method = OfflinePaymentMethod::find($request->method_id); // also one that was switched off while the customer paid
        try {
            if (isset($method)) {
                $fields = array_column($method->method_informations, 'customer_input');
                $values = $request->all();

                $offline_payment_info['method_id'] = $request->method_id;
                $offline_payment_info['method_name'] = $method->method_name;
                foreach ($fields as $field) {
                    if (key_exists($field, $values)) {
                        $offline_payment_info[$field] = $values[$field];
                    }
                }
            }

            $OfflinePayments = OfflinePayments::firstOrNew(['order_id' => $order->id]);

            $OfflinePayments->payment_info = json_encode($offline_payment_info);
            $OfflinePayments->customer_note = $request->customer_note;
            $OfflinePayments->method_fields = json_encode($method?->method_fields);
            DB::beginTransaction();
            $OfflinePayments->save();
            $order->save();
            DB::commit();

            $data = [
                'title' => translate('Order_Notification'),
                'description' => translate('messages.new_order_push_description'),
                'order_id' => $order->id,
                'image' => '',
                'module_id' => $order->module_id,
                'order_type' => $order->order_type,
                'zone_id' => $order->zone_id,
                'type' => 'new_order',
            ];
            Helpers::send_push_notif_to_topic($data, 'admin_message', 'order_request', url('/') . '/admin/order/list/all');

            return response()->json([
                'payment' => 'success'
            ], 200);
        } catch (\Exception $exception) {
            info([$exception->getFile(), $exception->getLine(), $exception->getMessage()]);
            DB::rollBack();
            return response()->json(['payment' => $exception->getMessage()], 403);
        }
    }


    public function update_offline_payment_info(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        // Scope to the caller: this endpoint is guest-reachable, and without an
        // owner filter anyone could rewrite the payment info of any order.
        $order = Order::scopedToRequester($request)->where('id', $request->order_id)->firstOrfail();

        $info = OfflinePayments::where('order_id', $order->id)->firstOrfail();
        $old_data =   json_decode($info->payment_info, true);
        $method_id = data_get($old_data, 'method_id', null);
        $offline_payment_info = [];
        $method = OfflinePaymentMethod::where('id', $method_id)->first();
        if (isset($method)) {
            $fields = array_column($method->method_informations, 'customer_input');
            $values = $request->all();

            $offline_payment_info['method_id'] = $method->id;
            $offline_payment_info['method_name'] = $method->method_name;
            foreach ($fields as $field) {
                if (key_exists($field, $values)) {
                    $offline_payment_info[$field] = $values[$field];
                }
            }
        }

        $info->customer_note = $request->customer_note ?? $info->customer_note;
        $info->payment_info = json_encode($offline_payment_info);
        $info->status = 'pending';
        $info->save();

        Helpers::send_order_notification($order);

        return response()->json(['payment' => 'Payment_Info_Updated_successfully'], 200);
    }



    public function order_again(Request $request)
    {
        if (!$request->hasHeader('zoneId')) {
            $errors = [];
            array_push($errors, ['code' => 'zoneId', 'message' => translate('messages.zone_id_required')]);
            return response()->json([
                'errors' => $errors
            ], 403);
        }

        $longitude = $request->header('longitude') ?? 0;
        $latitude = $request->header('latitude') ?? 0;

        $zone_id = json_decode($request->header('zoneId'), true);
        $data = Store::withOpen($longitude, $latitude)->wherehas('orders', function ($q) use ($request) {
            $q->where('user_id', $request->user()->id)->where('is_guest', 0)->latest();
        })
            // Scoped to the module only when the app is in one. The dashboard
            // sends no moduleId (it is module-less by design), and
            // `where('module_id', null)` matched nothing, so its "Order again"
            // rail was empty on every cold start. With no module, the user's
            // recent stores across all modules are the right answer.
            ->when($request->header('moduleId'), function ($q, $moduleId) {
                $q->where('module_id', $moduleId);
            })
            ->withcount('items')
            ->with(['itemsForReorder'])
            ->Active()
            ->whereIn('zone_id', $zone_id)
            ->take(20)

            ->orderBy('open', 'desc')
            ->get()
            ->map(function ($data) {
                $data->items = $data->itemsForReorder->take(5);
                unset($data->itemsForReorder);
                return $data;
            });

        return response()->json(Helpers::store_data_formatting($data, true), 200);
    }

    public function reorder(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        $user = $request->user;
        if (!$user) {
            return response()->json([
                'errors' => [['code' => 'auth', 'message' => translate('messages.unauthenticated')]]
            ], 401);
        }

        $order = Order::with('details')
            ->where('user_id', $user->id)
            ->where('is_guest', 0)
            ->find($request->order_id);

        if (!$order) {
            return response()->json([
                'errors' => [['code' => 'order', 'message' => translate('messages.not_found')]]
            ], 404);
        }

        $added = [];
        $unavailable = [];
        $module_id = $order->module_id;

        foreach ($order->details as $detail) {
            $item = Item::active()
                ->when(config('module.current_module_data'), function($query) {
                    $query->module(config('module.current_module_data')['id']);
                })
                ->find($detail->item_id);

            // Resolve item name from the stored item_details snapshot
            $itemDetails = is_string($detail->item_details)
                ? json_decode($detail->item_details, true)
                : $detail->item_details;
            $itemName = $itemDetails['name'] ?? 'Unknown';

            if (!$item) {
                $unavailable[] = [
                    'item_id' => $detail->item_id,
                    'item_name' => $itemName,
                    'reason' => 'item_not_available',
                ];
                continue;
            }

            // Check stock for non-food modules
            if (config('module.current_module_data')
                && config('module.current_module_data')['module_type'] !== 'food'
                && $item->stock !== null
                && $item->stock <= 0) {
                $unavailable[] = [
                    'item_id' => $detail->item_id,
                    'item_name' => $item->name,
                    'reason' => 'out_of_stock',
                ];
                continue;
            }

            // Check if item already in cart
            $existingCart = Cart::where('item_id', $item->id)
                ->whereIn('item_type', [Item::class, 'Item'])
                ->where('user_id', $user->id)
                ->where('is_guest', 0)
                ->where('module_id', $module_id)
                ->first();

            if ($existingCart) {
                $added[] = [
                    'item_id' => $item->id,
                    'item_name' => $item->name,
                    'status' => 'already_in_cart',
                ];
                continue;
            }

            // Parse variation from order detail
            $variation = $detail->variation;
            if (is_string($variation)) {
                $variation = json_decode($variation, true) ?? [];
            }

            // Parse add-ons from order detail
            $addOns = is_string($detail->add_ons)
                ? json_decode($detail->add_ons, true)
                : ($detail->add_ons ?? []);
            $addOnIds = [];
            $addOnQtys = [];
            if (is_array($addOns)) {
                foreach ($addOns as $addon) {
                    if (isset($addon['id'])) {
                        $addOnIds[] = $addon['id'];
                        $addOnQtys[] = $addon['quantity'] ?? 1;
                    }
                }
            }

            $cart = new Cart();
            $cart->user_id = $user->id;
            $cart->module_id = $module_id;
            $cart->item_id = $item->id;
            $cart->is_guest = 0;
            $cart->item_type = Item::class;
            $cart->price = $item->price; // Use current price
            $cart->quantity = $detail->quantity;
            $cart->variation = json_encode($variation);
            $cart->add_on_ids = json_encode($addOnIds);
            $cart->add_on_qtys = json_encode($addOnQtys);
            // "Ready to eat" last time is "ready to eat" again.
            $cart->preference = \App\Support\ProducePreference::sanitize($detail->preference);
            $cart->save();

            $added[] = [
                'item_id' => $item->id,
                'item_name' => $item->name,
                'status' => 'added',
                'price' => $item->price,
            ];
        }

        $addedCount = count(array_filter($added, fn($a) => $a['status'] === 'added'));

        return response()->json([
            'message' => $addedCount > 0
                ? translate('messages.items_added_to_cart')
                : translate('messages.no_items_could_be_added'),
            'added' => $added,
            'unavailable' => $unavailable,
            'added_count' => $addedCount,
            'unavailable_count' => count($unavailable),
        ], 200);
    }


    private function createCashBackHistory($order_amount, $user_id, $order_id)
    {
        $cashBack =  Helpers::getCalculatedCashBackAmount(amount: $order_amount, customer_id: $user_id);
        if (data_get($cashBack, 'calculated_amount') > 0) {
            $CashBackHistory = new CashBackHistory();
            $CashBackHistory->user_id = $user_id;
            $CashBackHistory->order_id = $order_id;
            $CashBackHistory->calculated_amount = data_get($cashBack, 'calculated_amount');
            $CashBackHistory->cashback_amount = data_get($cashBack, 'cashback_amount');
            $CashBackHistory->cash_back_id = data_get($cashBack, 'id');
            $CashBackHistory->cashback_type = data_get($cashBack, 'cashback_type');
            $CashBackHistory->min_purchase = data_get($cashBack, 'min_purchase');
            $CashBackHistory->max_discount = data_get($cashBack, 'max_discount');
            $CashBackHistory->save();

            $CashBackHistory?->order()->update([
                'cash_back_id' => $CashBackHistory->id
            ]);
        }
        return true;
    }


    public function automatedMessage(Request $request)
    {
        $limit = $request->query('limit', 25);
        $offset = $request->query('offset', 1);
        $messages = AutomatedMessage::orderBy('id', 'desc')->where('status', 1)->select(['id', 'message'])
            ->paginate($limit, ['*'], 'page', $offset);
        $messages->makeHidden(['translations']);
        $data = [
            'total_size' => $messages->total(),
            'limit' => $limit,
            'offset' => $offset,
            'data' => $messages->items()
        ];

        return response()->json($data, 200);
    }


    public function place_order(Request $request)
    {
        return $this->new_place_order($request);
    }
    public function prescription_place_order(Request $request)
    {
        return $this->new_place_order($request, true);
    }

    public function getTaxFromCart(Request $request)
    {
        return $this->getCalculatedTax($request);
    }

    public function getSurgePriceAmount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'zone_id' => 'required',
            'module_id' => 'required',
            'date_time' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }

        return $this->getSurgePrice($request->zone_id, $request->module_id, $request->date_time);
    }
}
