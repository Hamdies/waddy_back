{{-- The sales report (RD-4): the store app's numbers, each one opening its orders below. --}}
@extends('layouts.vendor.next')

@php
    use App\Http\Controllers\Vendor\ReportController;
    use App\Services\StoreOrderBoard;
    use App\Services\StoreSalesReportService;
    use App\Support\AppClock;
    use Illuminate\Support\Carbon;

    $cash = fn ($amount) => StoreOrderBoard::money($amount);
    ['current' => $now, 'previous' => $before, 'health' => $health, 'earnings' => $earnings] = $report;
    $before['orders'] || $before['sales'] ?: $before = null;
    $than = $range->key === 'custom' ? __('panel.than_custom', ['days' => $range->days()]) : __("panel.than_$range->key");
    // "+12%", and whether that is good news. $less: a smaller number is the better one.
    $change = function (string $key, bool $less = false) use ($now, $before) {
        if (!$before || !$before[$key] || $now[$key] === null) {
            return null;
        }
        $percent = (int) round(100 * ($now[$key] - $before[$key]) / $before[$key]);

        return ['words' => "\u{2066}" . ($percent > 0 ? '+' : ($percent < 0 ? '−' : '')) . abs($percent) . "%\u{2069}", 'tone' => $percent === 0 ? '' : (($percent > 0) !== $less ? 'wp-good' : 'wp-bad')];
    };
    $at = fn (string $group) => route('vendor.report.sales', $range->query() + ['show' => $group]) . '#orders';

    // One day is shown by hour, from the first hour with a sale to the last.
    $hourly = $range->days() === 1;
    $bars = collect($report['buckets'])->values();
    if ($hourly) {
        $used = $bars->filter(fn ($bar) => $bar['orders'] > 0)->keys();
        $first = min($used->first() ?? 9, 16);
        $bars = $bars->slice($first, max(($used->last() ?? 0) - $first + 1, 8))->values();
    }
    $top = max(1, $bars->max('sales'));
    $best = $bars->max('sales') > 0 ? $bars->search(fn ($bar) => $bar['sales'] === $bars->max('sales')) : null;
    $step = (int) ceil($bars->count() / 12);
    $named = fn (string $start, string $how) => Carbon::parse($start, AppClock::timezone())->locale(app()->getLocale())->translatedFormat($how);
    $counts = [null => $health['placed'], 'delivered' => $health['delivered'], 'late' => $health['late'], 'rejected' => $health['rejected'], 'canceled' => $health['canceled'] + $health['failed'], 'refunded' => $health['refunded']];
@endphp

@section('title', __('panel.sales'))

@include('vendor-views.money._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.sales') }}</h1>
    @include('vendor-views.money._dates', ['choices' => ['today', 'week', 'month'], 'keep' => ['show' => $show], 'file' => 'vendor.report.sales-export'])

    <div class="wm-two wm-top wh-first">
        <section class="wh-card wh-today">
            <h2>{{ __('panel.sales_of', ['when' => $range->key === 'today' ? __('panel.range_today') : $range->words()]) }}</h2>
            <strong>{{ $cash($now['sales']) }}</strong>
            <p>{{ ($sales = $change('sales')) ? $sales['words'] . ' ' . $than : __('panel.than_nothing') }}</p>
            <dl>
                <div><dt>{{ __('panel.today_orders') }}</dt><dd>{{ $now['orders'] }}</dd><small>{{ $change('orders')['words'] ?? '' }}</small></div>
                <div><dt>{{ __('panel.average_order') }}</dt><dd>{{ $cash($now['avg_order_value']) }}</dd><small>{{ $change('avg_order_value')['words'] ?? '' }}</small></div>
            </dl>
        </section>
        <section class="wh-card">
            <div class="wh-row"><h2>{{ __($hourly ? 'panel.sales_by_hour' : 'panel.sales_by_day') }}</h2></div>
            @if ($best === null)
                <p class="wm-none">{{ __('panel.sales_empty') }}</p>
            @else
                <ul class="wh-bars wm-bars" @if ($bars->count() > 45) data-many @endif>
                    @foreach ($bars as $i => $bar)
                        <li data-tip="{{ $words = __('panel.sales_bar', ['when' => $named($bar['start'], $hourly ? 'g a' : 'l j M'), 'sales' => $cash($bar['sales']), 'orders' => $bar['orders']]) }}">
                            <span class="wh-said">{{ $words }}</span>
                            <span class="wh-pair" aria-hidden="true">@if ($i === $best)<b>{{ $cash($bar['sales']) }}</b>@endif<i style="height:{{ round(max(0, 100 * $bar['sales'] / $top), 1) }}%"></i></span>
                            <small aria-hidden="true">{{ $i % $step === 0 ? $named($bar['start'], $hourly ? 'g a' : ($bars->count() <= 7 ? 'D' : 'j M')) : '' }}</small>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <div class="wm-three">
        <section class="wh-card">
            <h2>{{ __('panel.where_money') }}</h2>
            <dl class="wm-sum">
                <div><dt><a href="{{ $at('delivered') }}">{{ __('panel.where_sold') }}</a></dt><dd>{{ $cash($earnings['gross']) }}</dd></div>
                @if ($earnings['refunds'] > 0)<div><dt><a href="{{ $at('refunded') }}">{{ __('panel.where_refunds') }}</a></dt><dd>{{ $cash(-$earnings['refunds']) }}</dd></div>@endif
                @if ($earnings['complaints'] > 0)<div><dt><a href="{{ $at('complaints') }}">{{ __('panel.where_complaints') }}</a></dt><dd>{{ $cash(-$earnings['complaints']) }}</dd></div>@endif
                <div><dt>{{ __('panel.commission') }}@if ($earnings['commission_percentage'] > 0) <bdi>{{ round($earnings['commission_percentage'], 2) }}%</bdi>@endif</dt><dd>{{ $cash(-$earnings['commission']) }}</dd></div>
                @php($other = round($earnings['other'] - $earnings['complaints'], 2))
                @if ($other != 0)<div><dt>{{ __('panel.where_other') }}</dt><dd>{{ $cash(-$other) }}</dd></div>@endif
                <div><dt>{{ __('panel.you_receive') }}</dt><dd>{{ $cash($earnings['net']) }}</dd></div>
            </dl>
            @if ($earnings['cash_collected'] > 0)<p class="wh-quiet"><a class="wm-a" href="{{ $at('cash') }}">{{ __('panel.where_cash', ['amount' => $cash($earnings['cash_collected'])]) }}</a></p>@endif
        </section>

        <section class="wh-card">
            <h2>{{ __('panel.how_orders') }}</h2>
            <ul class="wm-health">
                @foreach (['delivered' => 'good', 'late' => 'warm', 'rejected' => 'bad', 'canceled' => 'bad', 'refunded' => 'bad'] as $group => $tone)
                    <li><a href="{{ $at($group) }}"><span>{{ __("panel.group_$group") }}<small>{{ __("panel.group_{$group}_about") }}</small></span>
                        <b @if ($counts[$group]) class="wp-{{ $tone }}" @endif>{{ $counts[$group] }}@if ($counts[$group] && $health['placed'])<small>{{ round(100 * $counts[$group] / $health['placed']) }}%</small>@endif</b></a></li>
                @endforeach
            </ul>
        </section>

        <section class="wh-card">
            <h2>{{ __('panel.top_products') }}</h2>
            @forelse ($report['top_items'] as $item)
                @if ($loop->first)<ol class="wm-top5">@endif
                <li><span>{{ $item['name'] }}<small>{{ __('panel.sold_count', ['count' => $item['quantity']]) }}</small></span><b>{{ $cash($item['sales']) }}</b><i style="inline-size:{{ round(100 * $item['sales'] / max(1, $report['top_items'][0]['sales'])) }}%"></i></li>
                @if ($loop->last)</ol>@endif
            @empty
                <p class="wm-none">{{ __('panel.sales_empty') }}</p>
            @endforelse
            <dl class="wm-sum wm-small">
                <div><dt>{{ __($kitchen ? 'panel.average_prep' : 'panel.average_pick') }}</dt><dd>{{ $now['prep_minutes'] === null ? '–' : __('panel.minutes', ['min' => round($now['prep_minutes'])]) }} @if ($prep = $change('prep_minutes', true))<small class="{{ $prep['tone'] }}">{{ $prep['words'] }}</small>@endif</dd></div>
                <div><dt>{{ __('panel.average_rating') }}</dt><dd>{{ $now['rating'] === null ? '–' : $now['rating'] }} @if ($now['rating_count'])<small>{{ __('panel.rating_count', ['count' => $now['rating_count']]) }}</small>@endif</dd></div>
            </dl>
        </section>
    </div>

    <section class="wh-card wm-list" id="orders">
        <div class="wm-over">
            <h2>{{ __('panel.orders') }}</h2>
            <nav class="wm-chips" aria-label="{{ __('panel.history_filter') }}">
                @foreach ($counts as $group => $count)
                    @if (!$group || $count || $show === $group)
                        <a href="{{ $group ? $at($group) : route('vendor.report.sales', $range->query()) . '#orders' }}" @if ((string) $show === (string) $group) aria-current="true" @endif>{{ __($group ? "panel.group_$group" : 'panel.show_all') }} <b>{{ $count }}</b></a>
                    @endif
                @endforeach
                @if (in_array($show, ['complaints', 'cash'], true))<a href="{{ $at($show) }}" aria-current="true">{{ __("panel.group_$show") }} <b>{{ $orders->total() }}</b></a>@endif
            </nav>
        </div>
        @if ($orders->isEmpty())
            <p class="wm-none">{{ __('panel.history_none') }}</p>
        @else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.order') }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col">{{ __('panel.history_state') }}</th><th scope="col" class="wm-end">{{ __('panel.bill_total') }}</th><th scope="col" class="wm-end">{{ __('panel.commission') }}</th><th scope="col" class="wm-end">{{ __('panel.you_receive') }}</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php($got = $order->order_status === 'delivered' ? $money[$order->id] ?? null : null)
                        <tr>
                            <td>@if ($canOrders)<a class="wm-a" href="{{ route('vendor.order.details', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@else<b><bdi>#{{ $order->id }}</bdi></b>@endif
                                <small>{{ __($order->payment_method === 'cash_on_delivery' ? 'panel.board_cash' : 'panel.board_card') }}</small></td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($order->created_at) }}</td>
                            <td data-label="{{ __('panel.history_state') }}"><span class="wm-state" data-state="{{ $order->order_status === 'delivered' ? 'paid' : (in_array($order->order_status, ['canceled', 'failed', 'refunded'], true) ? 'refused' : 'waiting') }}">{{ ReportController::state($order->order_status) }}</span></td>
                            <td class="wm-end" data-label="{{ __('panel.bill_total') }}">{{ $cash($order->order_amount) }}@if ($got && $got['refund'] > 0)<small class="wp-bad">{{ __('panel.order_refund', ['amount' => $cash($got['refund'])]) }}</small>@endif</td>
                            <td class="wm-end" data-label="{{ __('panel.commission') }}">{{ $got ? $cash($got['commission']) : '–' }}</td>
                            <td class="wm-end" data-label="{{ __('panel.you_receive') }}"><b>{{ $got ? $cash($got['net']) : '–' }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $orders])
        @endif
    </section>
@endsection
