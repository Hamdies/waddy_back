<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\DisbursementDetails;
use App\Services\SheetDownload;
use App\Services\StoreFind;
use App\Services\StoreMoney;
use App\Services\StoreIdeas;
use App\Services\StoreMoneyLists;
use App\Services\StorePerformanceInsightsService;
use App\Services\StoreSalesReportService;
use App\Support\AppClock;
use App\Support\MoneyRange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** The Money pages with numbers (RD-4). They read what the store app reads, so both show the same. */
class ReportController extends Controller
{
    /** A longer range would load too many orders at once; the lists below have no such limit. */
    private const SALES_DAYS = 92;
    private const LISTS = ['month', 'today', 'week', 'quarter', 'year', 'all'];

    public function sales(Request $request)
    {
        $store = Helpers::get_store_data();
        $range = self::salesRange($request);
        $show = self::group($request);
        $orders = StoreSalesReportService::orders($store, $range->from, $range->to, $show)->latest('created_at')->latest('id')
            ->paginate(20, ['id', 'order_amount', 'order_status', 'payment_method', 'created_at'])->withQueryString()->fragment('orders');

        return view('vendor-views.money.sales', [
            'range' => $range,
            'show' => $show,
            'report' => StoreSalesReportService::build($store, $range->key, null, $range->key === 'custom' ? $range : null),
            'orders' => $orders,
            'money' => StoreSalesReportService::moneyOf($orders->pluck('id')),
            'kitchen' => $store->module?->module_type === 'food',
            'canOrders' => (bool) Helpers::employee_module_permission_check('order'),
        ]);
    }

    public function sales_export(Request $request)
    {
        $store = Helpers::get_store_data();
        $range = self::salesRange($request);
        $orders = StoreSalesReportService::orders($store, $range->from, $range->to, self::group($request))
            ->select(['id', 'order_amount', 'order_status', 'payment_method', 'created_at']);
        $titles = ['order', 'history_when', 'history_state', 'sheet_paid_by', 'bill_total', 'commission', 'sheet_refund', 'you_receive'];

        return self::download($request, 'Sales', $range, $titles, (function () use ($orders) {
            foreach ($orders->toBase()->lazyByIdDesc(500, 'id')->chunk(500) as $chunk) {
                $money = StoreSalesReportService::moneyOf($chunk->pluck('id')->collect());
                foreach ($chunk as $order) {
                    $got = $money[$order->id] ?? null;
                    $counts = $order->order_status === 'delivered';
                    yield [$order->id, self::moment($order->created_at), self::state($order->order_status), __($order->payment_method === 'cash_on_delivery' ? 'panel.board_cash' : 'panel.board_card'),
                        (float) $order->order_amount, $counts && $got ? $got['commission'] : null, $counts && $got ? $got['refund'] : null, $counts && $got ? $got['net'] : null];
                }
            }
        })());
    }

    private static function salesRange(Request $request): MoneyRange
    {
        return MoneyRange::read($request, ['week', 'today', 'month'], self::SALES_DAYS);
    }

    private static function group(Request $request): ?string
    {
        return in_array($request->query('show'), StoreSalesReportService::SHOW, true) ? $request->query('show') : null;
    }

    public function insights(Request $request)
    {
        $period = array_key_exists((string) $request->query('period'), StorePerformanceInsightsService::PERIODS) ? $request->query('period') : 'month';

        $ideas = new StoreIdeas(Helpers::get_store_data());
        $canOffer = Helpers::employee_module_permission_check('campaign') && !$ideas->hasDiscount();

        return view('vendor-views.money.insights', [
            'quiet' => $canOffer ? $ideas->quietHours() : null,
            'period' => $period,
            'insights' => json_decode(json_encode(StorePerformanceInsightsService::build(Helpers::get_store_data(), $period)), true),
            'canItems' => (bool) Helpers::employee_module_permission_check('item'),
        ]);
    }

    public function expense_report(Request $request)
    {
        $range = MoneyRange::read($request, self::LISTS);
        $expenses = StoreMoneyLists::expenses(Helpers::get_store_id(), ...$range->stored(), order: self::typed($request));
        $types = (clone $expenses)->reorder()->toBase()->groupBy('type')->selectRaw('type, SUM(amount) AS amount, COUNT(*) AS times')->get()->sortByDesc('amount');

        return view('vendor-views.money.expenses', [
            'range' => $range,
            'search' => self::typed($request),
            'types' => $types,
            'expenses' => $expenses->paginate(25)->withQueryString(),
            'canOrders' => (bool) Helpers::employee_module_permission_check('order'),
        ]);
    }

    public function expense_export(Request $request)
    {
        $range = MoneyRange::read($request, self::LISTS);
        $expenses = StoreMoneyLists::expenses(Helpers::get_store_id(), ...$range->stored(), order: self::typed($request))->reorder()->toBase();

        return self::download($request, 'Expenses', $range, ['order', 'history_when', 'expense_type', 'expense_amount'], (function () use ($expenses) {
            foreach ($expenses->lazyByIdDesc(500) as $row) {
                yield [$row->order_id, self::moment($row->created_at), self::expense($row->type), (float) $row->amount];
            }
        })());
    }

    public function disbursement_report(Request $request)
    {
        $range = MoneyRange::read($request, ['all', 'month', 'quarter', 'year']);
        $status = self::payoutState($request);
        $payouts = self::payouts($range);
        $totals = (clone $payouts)->toBase()->groupBy('status')->selectRaw('status, SUM(disbursement_amount) AS amount')->pluck('amount', 'status');

        return view('vendor-views.money.payouts', [
            'range' => $range,
            'status' => $status,
            'totals' => $totals,
            'payouts' => $payouts->with('withdraw_method')->when($status, fn ($query) => $query->where('status', $status))->latest()->latest('id')->paginate(25)->withQueryString(),
            'money' => StoreMoney::state(Helpers::get_store_data()->vendor),
        ]);
    }

    public function disbursement_report_export(Request $request)
    {
        $range = MoneyRange::read($request, ['all', 'month', 'quarter', 'year']);
        $payouts = self::payouts($range)->with('withdraw_method')->when(self::payoutState($request), fn ($query, $status) => $query->where('status', $status));

        return self::download($request, 'Payouts', $range, ['payout', 'history_when', 'history_state', 'payout_to', 'payout_amount'], (function () use ($payouts) {
            foreach ($payouts->lazyByIdDesc(500) as $row) {
                yield [$row->disbursement_id, self::moment($row->created_at), __("panel.payout_$row->status"), $row->withdraw_method?->method_name, $row->disbursement_amount];
            }
        })());
    }

    private static function payouts(MoneyRange $range)
    {
        return DisbursementDetails::where('store_id', Helpers::get_store_id())->whereBetween('created_at', $range->stored());
    }

    private static function payoutState(Request $request): ?string
    {
        return in_array($request->query('status'), ['pending', 'completed', 'canceled'], true) ? $request->query('status') : null;
    }

    public function vendorTax(Request $request)
    {
        $range = MoneyRange::read($request, self::LISTS);
        $tax = StoreMoneyLists::tax(Helpers::get_store_id(), ...$range->stored(), order: self::typed($request));

        return view('vendor-views.money.tax', [
            'range' => $range,
            'search' => self::typed($request),
            'summary' => $tax['summary'],
            'names' => $tax['names'],
            'orders' => $tax['orders']->paginate(25)->withQueryString(),
            'canOrders' => (bool) Helpers::employee_module_permission_check('order'),
        ]);
    }

    public function vendorTaxExport(Request $request)
    {
        $range = MoneyRange::read($request, self::LISTS);
        $orders = StoreMoneyLists::tax(Helpers::get_store_id(), ...$range->stored(), order: self::typed($request))['orders']->reorder();

        return self::download($request, 'Tax', $range, ['order', 'history_when', 'bill_total', 'bill_tax', 'tax_kinds'], (function () use ($orders) {
            foreach ($orders->lazyByIdDesc(500) as $order) {
                yield [$order->id, self::moment($order->created_at), (float) $order->order_amount, (float) $order->total_tax_amount,
                    $order->orderTaxes->map(fn ($tax) => "$tax->tax_name: " . round($tax->tax_amount, 2))->implode(', ')];
            }
        })());
    }

    // ------------------------------------------------------------------ words

    /** What an expense is called; a type added later shows its own name. */
    public static function expense(string $type): string
    {
        return trans()->has("panel.expense_$type") ? __("panel.expense_$type") : ucfirst(str_replace('_', ' ', $type));
    }

    public static function state(string $status): string
    {
        $state = StoreFind::STATES[$status] ?? null;

        return $state ? __("panel.state_$state") : ucfirst(str_replace('_', ' ', $status));
    }

    private static function typed(Request $request): ?string
    {
        return is_string($request->query('search')) ? trim(mb_substr($request->query('search'), 0, 100)) ?: null : null;
    }

    /** A date a sheet can sort by, in the store's time. */
    private static function moment($time): string
    {
        return Carbon::parse($time)->timezone(AppClock::timezone())->format('Y-m-d H:i');
    }

    /** @param  string[]  $titles  names of texts in lang/panel.php */
    private static function download(Request $request, string $name, MoneyRange $range, array $titles, iterable $rows)
    {
        $dates = $range->key === 'all' ? '' : '_' . $range->from->format('Y-m-d') . '_' . $range->to->format('Y-m-d');

        return SheetDownload::make("$name$dates." . ($request->query('as') === 'csv' ? 'csv' : 'xlsx'), array_map(fn ($title) => __("panel.$title"), $titles), $rows);
    }
}
