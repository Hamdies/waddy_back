<?php

namespace App\Http\Controllers\Vendor;

use App\Support\StoreOwned;
use App\Models\Order;
use App\Models\OrderCancelReason;
use App\Models\Store;
use App\Models\Coupon;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\CentralLogics\CouponLogic;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Traits\PlaceNewOrder;
use App\Services\SheetDownload;
use App\Services\StoreOrderBoard;
use App\Services\StoreOrderStep;
use Brian2694\Toastr\Facades\Toastr;


class OrderController extends Controller
{
    use PlaceNewOrder;
    /** Statuses that had a page each before the live board; old bookmarks still use them. */
    private const ON_BOARD = ['pending', 'confirmed', 'cooking', 'ready_for_delivery', 'item_on_the_way'];

    /** Orders that are over, or for later. Running ones are on the live board. */
    public function list(Request $request, $status)
    {
        if (in_array($status, self::ON_BOARD, true) && blank($request->search)) {
            return redirect()->route('vendor.order.board');
        }
        $orders = self::filtered($status, $request->search)->with('customer')->paginate(config('default_pagination'))->withQueryString();

        $forgotten = StoreOrderBoard::forgotten(Helpers::get_store_data())->exists();

        return view('vendor-views.order.list', compact('orders', 'status', 'forgotten'));
    }

    /** The store's orders of one status, newest first. */
    private static function filtered(string $status, ?string $search)
    {
        $store = Helpers::get_store_data();
        $own = fn ($query) => StoreOrderBoard::storeConfirms($store) ? $query : $query->where(fn ($q) => $q->where('order_status', '<>', 'pending')->orWhere('order_type', 'take_away'));
        $words = preg_split('/\s+/', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY);

        return Order::when($status === 'searching_for_deliverymen', fn ($query) => $query->SearchingForDeliveryman())
            ->when($status === 'pending', fn ($query) => $own($query->where('order_status', 'pending')))
            ->when($status === 'confirmed', fn ($query) => $query->whereIn('order_status', ['confirmed', 'accepted'])->whereNotNull('confirmed'))
            ->when($status === 'cooking', fn ($query) => $query->where('order_status', 'processing'))
            ->when($status === 'ready_for_delivery', fn ($query) => $query->where('order_status', 'handover'))
            ->when($status === 'item_on_the_way', fn ($query) => $query->where('order_status', 'picked_up'))
            ->when($status === 'delivered', fn ($query) => $query->Delivered())
            ->when($status === 'canceled', fn ($query) => $query->whereIn('order_status', ['canceled', 'failed']))
            ->when($status === 'refund_requested', fn ($query) => $query->where('order_status', 'refund_requested'))
            ->when($status === 'refunded', fn ($query) => $query->Refunded())
            ->when($status === 'scheduled', fn ($query) => $own($query->Scheduled()->whereNotIn('order_status', ['failed', 'canceled', 'refund_requested', 'refunded', 'delivered'])))
            ->when($status === 'unfinished', fn ($query) => $query->whereIn('orders.id', StoreOrderBoard::forgotten($store)->select('orders.id')))
            ->when($status === 'all', fn ($query) => $own($query))
            ->when(in_array($status, ['pending', 'confirmed'], true), fn ($query) => $query->OrderScheduledIn(30))
            ->when($words, fn ($query) => $query->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $word = ltrim($word, '#');
                    $q->orWhere('orders.id', 'like', "%$word%")->orWhere('transaction_reference', 'like', "%$word%")
                        ->orWhereHas('customer', fn ($customer) => $customer->where('f_name', 'like', "%$word%")->orWhere('l_name', 'like', "%$word%")->orWhere('phone', 'like', "%$word%"));
                }
            }))
            ->StoreOrder()->NotDigitalOrder()
            ->where('orders.store_id', $store->id)
            ->orderBy('schedule_at', $status === 'scheduled' ? 'asc' : 'desc')->orderBy('orders.id', 'desc');
    }

    public function export_orders($file_type, $status, $type, Request $request)
    {
        $orders = self::filtered($status, $request->search);

        $date = $status === 'scheduled' ? 'schedule_at' : 'created_at';
        $titles = ['messages.sl', 'messages.order_id', $date === 'schedule_at' ? 'messages.Scheduled_at' : 'messages.Date', 'messages.customer_name', 'messages.store_name', 'messages.item_price', 'messages.item_discount',
            'messages.coupon_discount', 'messages.discounted_amount', 'messages.tax', 'messages.total_amount', 'messages.payment_status', 'messages.order_status', 'messages.order_type'];

        return SheetDownload::make($file_type === 'csv' ? 'Orders.csv' : 'Orders.xlsx', array_map('translate', $titles), self::exportRows($orders, $date));
    }

    /** One row per order, read in groups so a store with many orders can export them all. */
    private static function exportRows($orders, string $date): \Generator
    {
        $store = Helpers::get_store_data()->name;
        $words = [];
        $say = function ($word) use (&$words) { // translate() reads the whole language file each time
            return $words[$word] ??= translate($word);
        };
        $line = 0;
        foreach ($orders->toBase()->pluck('orders.id')->chunk(500) as $ids) {
            $discounts = DB::table('order_details')->whereIn('order_id', $ids)->groupBy('order_id')->selectRaw('order_id, SUM(discount_on_item) AS discount')->pluck('discount', 'order_id');
            $group = Order::withoutGlobalScopes()->with(['customer' => fn ($query) => $query->withoutGlobalScopes()])->whereIn('id', $ids)->get()->keyBy('id');
            foreach ($ids as $id) {
                if (!$order = $group->get($id)) {
                    continue;
                }
                $amount = fn ($value) => round((float) $value, 2);
                yield [
                    ++$line, $order->id, Helpers::time_date_format($order->$date),
                    $order->customer ? trim($order->customer->f_name . ' ' . $order->customer->l_name) : $say('not_found'), $store,
                    $amount($order->order_amount - $order->dm_tips - $order->total_tax_amount - $order->delivery_charge + $order->coupon_discount_amount + $order->store_discount_amount),
                    $amount($discounts[$id] ?? 0), $amount($order->coupon_discount_amount), $amount($order->coupon_discount_amount + $order->store_discount_amount + $order->ref_bonus_amount),
                    $amount($order->total_tax_amount), $amount($order->order_amount), $say($order->payment_status), $say($order->order_status), $say($order->order_type),
                ];
            }
        }
    }

    public function details(Request $request,$id)
    {
        $order = Order::with(['details','offline_payments','customer'=>function($query){
            return $query->withCount('orders');
        },'delivery_man'=>function($query){
            return $query->withCount('orders');
        }])->where(['id' => $id, 'store_id' => Helpers::get_store_id()])->first();
        if (isset($order)) {
            $reasons=OrderCancelReason::where('status', 1)->where('user_type' ,'store' )->get();
            return view('vendor-views.order.order-view', compact('order' ,'reasons'));
        } else {
            Toastr::info('No more orders!');
            return back();
        }
    }

    public function status(Request $request)
    {
        $request->validate([
            'id' => 'required',
            'order_status' => 'required|in:confirmed,processing,handover,delivered,canceled',
            'reason' =>'required_if:order_status,canceled',
            'processing_time' => 'nullable|integer|min:1|max:' . StoreOrderStep::MAX_MINUTES,
        ],[
            'id.required' => 'Order id is required!'
        ]);

        $order = StoreOwned::inPanel(Order::class, $request->id);
        $error = StoreOrderStep::move($order, Helpers::get_store_data(), $request->order_status, [
            'minutes' => (int) $request->processing_time, 'otp' => $request->otp, 'reason' => $request->reason,
        ]);
        $error ? Toastr::warning(__($error)) : Toastr::success(translate('messages.order_status_updated'));

        return back();
    }

    public function update_shipping(Request $request, $id)
    {
        $request->validate([
            'contact_person_name' => 'required',
            'address_type' => 'required',
            'contact_person_number' => 'required',
            'address' => 'required'
        ]);

        $address = [
            'contact_person_name' => $request->contact_person_name,
            'contact_person_number' => $request->contact_person_number,
            'address_type' => $request->address_type,
            'address' => $request->address,
            'floor' => $request->floor,
            'road' => $request->road,
            'house' => $request->house,
            'longitude' => $request->longitude,
            'latitude' => $request->latitude,
            'created_at' => now(),
            'updated_at' => now()
        ];

        DB::table('customer_addresses')->where('id', $id)->update($address);
        Toastr::success('Delivery address updated!');
        return back();
    }

    public function generate_invoice($id)
    {
        $order = Order::where(['id' => $id, 'store_id' => Helpers::get_store_id()])->first();
        return view('vendor-views.order.invoice', compact('order'));
    }

    public function add_payment_ref_code(Request $request, $id)
    {
        Order::where(['id' => $id, 'store_id' => Helpers::get_store_id()])->update([
            'transaction_reference' => $request['transaction_reference']
        ]);

        Toastr::success('Payment reference code is added!');
        return back();
    }

    /** The order page shows a message; the live board asks in JSON. */
    private static function answer(bool $done, string $message)
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message], $done ? 200 : 422);
        }
        $done ? Toastr::success($message) : Toastr::error($message);

        return back();
    }

    public function edit_order_amount(Request $request)
    {

        $request->validate([
            'order_amount' => 'required|numeric|min:0',

        ]);

        $order = Order::where('store_id', Helpers::get_store_id())->find($request->order_id);
        if(!$order){
            return self::answer(false, translate('messages.Order_not_found'));
        }
        if(!in_array($order->order_status, ['pending','confirmed','processing','picked_up','handover','accepted']) ){
            return self::answer(false, translate('messages.Order_can_not_edit_a_completed_order'));
        }
        $store = Store::find($order->store_id);
        $coupon = null;
        $free_delivery_by = null;
        if ($order->coupon_code) {
            $coupon = Coupon::active()->where(['code' => $order->coupon_code])->first();
            if (isset($coupon)) {
                $staus = CouponLogic::is_valide($coupon, $order->user_id, $order->store_id);
                if ($staus == 407) {
                    return response()->json([
                        'errors' => [
                            ['code' => 'coupon', 'message' => translate('messages.coupon_expire')]
                        ]
                    ], 407);
                } else if ($staus == 406) {
                    return response()->json([
                        'errors' => [
                            ['code' => 'coupon', 'message' => translate('messages.coupon_usage_limit_over')]
                        ]
                    ], 406);
                } else if ($staus == 404) {
                    return response()->json([
                        'errors' => [
                            ['code' => 'coupon', 'message' => translate('messages.not_found')]
                        ]
                    ], 404);
                }
            } else {
                return response()->json([
                    'errors' => [
                        ['code' => 'coupon', 'message' => translate('messages.not_found')]
                    ]
                ], 404);
            }
        }

        $product_price = $request->order_amount;
        $total_addon_price = 0;
        $store_discount_amount = $order->store_discount_amount;

        // $discount=$order->store_discount_amount;
        $discount_on_product_by = $order->discount_on_product_by ?? 'vendor' ;

        $store_discount = Helpers::get_store_discount($store);
        $store_discount =  $store_discount ? $store_discount : ['discount' => 0, 'max_discount' => 0, 'min_purchase' => 0];
        $admin_discount = Helpers::checkAdminDiscount(price: $product_price + $total_addon_price, discount: $store_discount['discount'], max_discount: $store_discount['max_discount'], min_purchase: $store_discount['min_purchase']);

        $discount = $admin_discount;

        if($admin_discount > 0 && $discount == $admin_discount ){
                $discount_on_product_by =  'admin' ;
            }


        $order->discount_on_product_by= $discount_on_product_by;
        $store_discount_amount=$discount;
        $additionalCharges=[];


        $coupon_discount_amount = $coupon ? CouponLogic::get_discount($coupon, $product_price + $total_addon_price - $store_discount_amount) : 0;
        $total_price = $product_price + $total_addon_price - $store_discount_amount - $coupon_discount_amount;
        $total_price = max($total_price, 0);
        //Added service charge


   $settings = BusinessSetting::whereIn('key', [
                'dm_tips_status',
                'additional_charge_status',
                'additional_charge',
                'extra_packaging_data',
            ])->pluck('value', 'key');

            $dm_tips_manage_status     = $settings['dm_tips_status'] ?? null;
            $additional_charge_status  = $settings['additional_charge_status'] ?? null;
            $additional_charge         = $settings['additional_charge'] ?? null;

            $extra_packaging_data_raw  = $settings['extra_packaging_data'] ?? '';
            $extra_packaging_data      = json_decode($extra_packaging_data_raw, true) ?? [];


            //Added DM TIPS
            if ($dm_tips_manage_status == 1) {
                $order->dm_tips =$order->dm_tips ?? $request->dm_tips ?? 0;
            } else{
                $order->dm_tips = 0;
            }

            //Added service charge
            $order->additional_charge =$order->additional_charge;

            if ($additional_charge_status == 1) {
                $order->additional_charge = $additional_charge ?? 0;
                // $additionalCharges['tax_on_additional_charge'] = $order->additional_charge;
            }

            // extra packaging charge

            // $order->extra_packaging_amount =  (!empty($extra_packaging_data) && $request?->extra_packaging_amount > 0 && $store && ($extra_packaging_data[$store->module->module_type] == '1') && ($store?->storeConfig?->extra_packaging_status == '1')) ? $store?->storeConfig?->extra_packaging_amount : 0;

            // if ($order->extra_packaging_amount > 0) {
            //     $additionalCharges['tax_on_packaging_charge'] =  $order->extra_packaging_amount;
            // }

            $taxData =  \Modules\TaxModule\Services\CalculateTaxService::getCalculatedTax(
                    amount: $total_price,
                    productIds: [],
                    taxPayer: 'prescription',
                    storeData: true,
                    additionalCharges: $additionalCharges,
                    addonIds: [],
                    orderId: null,
                    storeId:  $store->id
                );

                $tax_amount = $taxData['totalTaxamount'];
                $tax_included = $taxData['include'];
                $orderTaxIds = $taxData['orderTaxIds'] ?? [];
                $tax_status = $tax_included ?  'included' : 'excluded';

                $order->total_tax_amount = round($tax_amount, config('round_up_to_digit'));
                $order->tax_status = $tax_status;

        $free_delivery_over = BusinessSetting::where('key', 'free_delivery_over')->first()->value;
        if (isset($free_delivery_over)) {
            if ($free_delivery_over <= $product_price + $total_addon_price - $coupon_discount_amount - $store_discount_amount) {
                $order->delivery_charge = 0;
                $free_delivery_by = 'admin';
            }
        }

        if ($store->free_delivery) {
            $order->delivery_charge = 0;
            $free_delivery_by = 'vendor';
        }

        if ($coupon) {
            if ($coupon->coupon_type == 'free_delivery') {
                if ($coupon->min_purchase <= $product_price + $total_addon_price - $store_discount_amount) {
                    $order->delivery_charge = 0;
                    $free_delivery_by = 'admin';
                }
            }
            // $coupon->increment('total_uses');
        }

        $order->coupon_discount_amount = round($coupon_discount_amount, config('round_up_to_digit'));
        $order->coupon_discount_title = $coupon ? $coupon->title : '';

        $order->store_discount_amount = round($store_discount_amount, config('round_up_to_digit'));
        $order->order_amount = round($total_price + $order->total_tax_amount + $order->additional_charge + $order->delivery_charge, config('round_up_to_digit'));
        $order->free_delivery_by = $free_delivery_by;
        $order->order_amount = $order->order_amount + $order->dm_tips;
        $order->save();
            $order?->orderTaxes()?->delete();
            if (count($orderTaxIds)) {
                \Modules\TaxModule\Services\CalculateTaxService::updateOrderTaxData(
                    orderId: $order->id,
                    orderTaxIds: $orderTaxIds,
                );
            }
        return self::answer(true, translate('messages.order_amount_updated'));
    }
    public function edit_discount_amount(Request $request)
    {
        $request->validate([
            'discount_amount' => 'required|numeric|min:0',

        ]);

        $order = Order::where('store_id', Helpers::get_store_id())->find($request->order_id);
        if(!$order){
            return self::answer(false, translate('messages.Order_not_found'));
        }

        if(!in_array($order->order_status, ['pending','confirmed','processing','picked_up','handover','accepted']) ){
            return self::answer(false, translate('messages.Order_can_not_edit_a_completed_order'));
        }
        $product_price = $order['order_amount']-$order['delivery_charge']-$order['total_tax_amount']-$order['dm_tips'] - $order->additional_charge  +$order->store_discount_amount;


        if($request->discount_amount > $product_price)
        {
            return self::answer(false, translate('messages.discount_amount_is_greater_then_product_amount'));
        }
        $order->store_discount_amount = round($request->discount_amount, config('round_up_to_digit'));

        $order->discount_on_product_by= 'vendor';

        $settings = BusinessSetting::whereIn('key', [
                'dm_tips_status',
                'additional_charge_status',
                'additional_charge',
                'extra_packaging_data',
            ])->pluck('value', 'key');

            $dm_tips_manage_status     = $settings['dm_tips_status'] ?? null;
            $additional_charge_status  = $settings['additional_charge_status'] ?? null;
            $additional_charge         = $settings['additional_charge'] ?? null;

            $extra_packaging_data_raw  = $settings['extra_packaging_data'] ?? '';
            $extra_packaging_data      = json_decode($extra_packaging_data_raw, true) ?? [];


            //Added DM TIPS
            if ($dm_tips_manage_status == 1) {
                $order->dm_tips =$order->dm_tips ?? $request->dm_tips ?? 0;
            } else{
                $order->dm_tips = 0;
            }

            //Added service charge
            $order->additional_charge =$order->additional_charge;

            if ($additional_charge_status == 1) {
                $order->additional_charge = $additional_charge ?? 0;
                // $additionalCharges['tax_on_additional_charge'] = $order->additional_charge;
            }

            // // extra packaging charge

            // $order->extra_packaging_amount =  (!empty($extra_packaging_data) && $request?->extra_packaging_amount > 0 && $store && ($extra_packaging_data[$store->module->module_type] == '1') && ($store?->storeConfig?->extra_packaging_status == '1')) ? $store?->storeConfig?->extra_packaging_amount : 0;

            // if ($order->extra_packaging_amount > 0) {
            //     $additionalCharges['tax_on_packaging_charge'] =  $order->extra_packaging_amount;
            // }



         $taxData =  \Modules\TaxModule\Services\CalculateTaxService::getCalculatedTax(
                    amount: $product_price-$request->discount_amount,
                    productIds: [],
                    taxPayer: 'prescription',
                    storeData: true,
                    additionalCharges: [],
                    addonIds: [],
                    orderId: null,
                    storeId:  $order->store_id
                );

                $tax_amount = $taxData['totalTaxamount'];
                $tax_included = $taxData['include'];
                $orderTaxIds = $taxData['orderTaxIds'] ?? [];
                $tax_status = $tax_included ?  'included' : 'excluded';

                $order->total_tax_amount = round($tax_amount, config('round_up_to_digit'));
                $order->tax_status = $tax_status;



        $order->order_amount = $product_price+$order['delivery_charge']+ $order->total_tax_amount +$order['dm_tips'] + $order->additional_charge  -$order->store_discount_amount;
        $order->save();
        $order?->orderTaxes()?->delete();
            if (count($orderTaxIds)) {
                \Modules\TaxModule\Services\CalculateTaxService::updateOrderTaxData(
                    orderId: $order->id,
                    orderTaxIds: $orderTaxIds,
                );
            }
        return self::answer(true, translate('messages.discount_amount_updated'));
    }

    public function add_order_proof(Request $request, $id)
    {
        $order = StoreOwned::inPanel(Order::class, $id);
        $img_names = $order->order_proof?json_decode($order->order_proof):[];
        $images = [];
        $total_file = count($request->order_proof) + count($img_names);
        if(!$img_names){
            $request->validate([
                'order_proof' => 'required|array|max:5',
            ]);
        }

        if ($total_file>5) {
            Toastr::error(translate('messages.order_proof_must_not_have_more_than_5_item'));
            return back();
        }

        if (!empty($request->file('order_proof'))) {
            foreach ($request->order_proof as $img) {
                $image_name = Helpers::upload('order/', 'png', $img);
                array_push($img_names, ['img'=>$image_name, 'storage'=> Helpers::getDisk()]);
            }
            $images = $img_names;
        }

        if(count($images)>0){
            $order->order_proof = json_encode($images);
        }
        $order->save();

        Toastr::success(translate('messages.order_proof_added'));
        return back();
    }


    public function remove_proof_image(Request $request)
    {
        $order = StoreOwned::inPanel(Order::class, $request['id']);
        $proof = isset($order->order_proof) ? json_decode($order->order_proof, true) : [];
        if (count($proof) < 2) {
            Toastr::warning(translate('all_image_delete_warning'));
            return back();
        }

        // The page sends the picture as {img, storage}; older rows hold only the file name.
        $file = fn ($image) => is_array($image) ? ($image['img'] ?? null) : $image;
        $name = $file($request['name']);
        $array = array_values(array_filter($proof, fn ($image) => $file($image) !== $name));
        abort_if(count($array) === count($proof), 404);

        $order->order_proof = json_encode($array);
        $order->save();
        Helpers::check_and_delete('order/', $name);
        Toastr::success(translate('order_proof_image_removed_successfully'));
        return back();
    }
}
