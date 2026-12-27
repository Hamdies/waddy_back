<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Models\BusinessSetting;
use App\Models\DisbursementDetails;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Validator;
use App\CentralLogics\Helpers;
use App\Services\StoreMoneyLists;
use App\Services\StorePerformanceInsightsService;
use App\Services\StoreSalesReportService;
use App\Support\AppClock;
use Carbon\Carbon;

class ReportController extends Controller
{
    public function expense_report(Request $request)
    {

        $validator = Validator::make($request->all(), [
            'limit' => 'required',
            'offset' => 'required',
            'from' => 'required',
            'to' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $limit = $request['limite'] ?? 25;
        $offset = $request['offset'] ?? 1;
        $from = $request->from;
        $to = $request->to;
        $store_id = $request->vendor->stores[0]->id;

        $expense = StoreMoneyLists::expenses($store_id, ...AppClock::days(Carbon::parse($from), Carbon::parse($to)), order: $request['search'])
            ->paginate($limit, ['*'], 'page', $offset);
        $data = [
            'total_size' => $expense->total(),
            'limit' => $limit,
            'offset' => $offset,
            'expense' => $expense->items()
        ];
        return response()->json($data, 200);
    }

    public function disbursement_report(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required',
            'offset' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $limit = $request['limit'] ?? 25;
        $offset = $request['offset'] ?? 1;

        $store_id = $request?->vendor?->stores[0]?->id;

        $total_disbursements = DisbursementDetails::where('store_id', $store_id)->orderBy('created_at', 'desc')->get();
        $paginator = DisbursementDetails::where('store_id', $store_id)->latest()->paginate($limit, ['*'], 'page', $offset);

        $paginator->each(function ($data) {
            $data->withdraw_method?->method_fields ?  $data->withdraw_method->method_fields = json_decode($data->withdraw_method?->method_fields, true) : '';
        });

        $data = [
            'total_size' => $paginator->total(),
            'limit' => $limit,
            'offset' => $offset,
            'pending' => (float) $total_disbursements->where('status', 'pending')->sum('disbursement_amount'),
            'completed' => (float) $total_disbursements->where('status', 'completed')->sum('disbursement_amount'),
            'canceled' => (float) $total_disbursements->where('status', 'canceled')->sum('disbursement_amount'),
            'complete_day' => (int) BusinessSetting::where(['key' => 'store_disbursement_waiting_time'])->first()?->value,
            'disbursements' => $paginator->items()
        ];
        return response()->json($data, 200);
    }



    public function vendorTax(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'required',
            'offset' => 'required',
            'from' => 'required',
            'to' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        $limit = $request['limite'] ?? 25;
        $offset = $request['offset'] ?? 1;
        $from = $request->from;
        $to = $request->to;
        $store_id = $request->vendor->stores[0]->id;



        [$startDate, $endDate] = AppClock::days(Carbon::createFromFormat('m/d/Y', trim($from)), Carbon::createFromFormat('m/d/Y', trim($to)));
        ['summary' => $summary, 'orders' => $orders, 'names' => $taxSummary] = StoreMoneyLists::tax($store_id, $startDate, $endDate, $request['search']);

        $totalOrders = $summary->total_orders;
        $totalOrderAmount = $summary->total_order_amount;
        $totalTax = $summary->total_tax;
        $orders = $orders->paginate($limit, ['*'], 'page', $offset);

        $data = [
            'total_size' => $orders->total(),
            'limit' => $limit,
            'offset' => $offset,
            'taxSummary' => $taxSummary,
            'totalOrders' => (int) $totalOrders,
            'totalOrderAmount' => (float) $totalOrderAmount,
            'totalTax' => (float)  $totalTax,
            'orders' => $orders->items()
        ];
        return response()->json($data, 200);

    }


    /** Store app Reports screen (period: today | week | month). */
    public function sales_report(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'period' => 'required|in:' . implode(',', array_keys(StoreSalesReportService::PERIODS)),
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        return response()->json(StoreSalesReportService::build($request->vendor->stores[0], $request['period']), 200);
    }

    public function insights(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'period' => 'required|in:' . implode(',', array_keys(StorePerformanceInsightsService::PERIODS)),
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::error_processor($validator)], 403);
        }
        return response()->json(StorePerformanceInsightsService::build($request->vendor->stores[0], $request['period']), 200);
    }
}
