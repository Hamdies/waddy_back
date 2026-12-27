{{-- What sells, when, and who comes back (RD-4): the store app's Insights. --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Services\StorePerformanceInsightsService;
    use App\Support\AppClock;
    use Illuminate\Support\Carbon;

    $cash = fn ($amount) => StoreOrderBoard::money($amount);
    ['hours' => $hours, 'customers' => $people, 'items' => $items, 'slow_items' => $slow] = $insights;
    $orders = $insights['orders'];
    $than = __("panel.than_$period");
    $sign = fn (int $change) => "\u{2066}" . ($change > 0 ? '+' : ($change < 0 ? '−' : '')) . abs($change) . "%\u{2069}";

    // Orders on an average day, by weekday and hour, for the hours that had any.
    $average = [];
    foreach ($hours['by_day_hour'] as $day => $row) {
        foreach ($row as $hour => $count) {
            $average[$day][$hour] = $hours['day_count'][$day] ? $count / $hours['day_count'][$day] : 0;
        }
    }
    $busy = array_keys(array_filter(range(0, 23), fn ($hour) => array_sum(array_column($average, $hour)) > 0));
    $open = $busy ? range(min($busy), max($busy)) : [];
    $most = $open ? max(array_map('max', $average)) : 0;
    $time = fn (int $hour) => Carbon::createFromTime($hour)->locale(app()->getLocale())->translatedFormat('g a');
    $dayName = fn (int $day) => Carbon::create(2026, 11, 1 + $day)->locale(app()->getLocale())->translatedFormat('l'); // 1 Nov 2026 is a Sunday
    $few = fn (float $count) => (string) ($count >= 10 ? round($count) : round($count, 1));
    $peak = [0, 0];
    foreach ($average as $day => $row) {
        foreach ($row as $hour => $count) {
            if ($count > $average[$peak[0]][$peak[1]]) {
                $peak = [$day, $hour];
            }
        }
    }
    $share = $people['total'] ? round(100 * $people['returning'] / $people['total']) : 0;
    $points = $people['rate'] !== null && $people['previous_rate'] !== null ? (int) round(100 * ($people['rate'] - $people['previous_rate'])) : null;
@endphp

@section('title', __('panel.insights'))

@include('vendor-views.money._files')
@push('scripts')
    @php($words = ['hidden' => __('panel.hidden_one'), 'undo' => __('panel.undo')])
    <script type="application/json" id="wm-words">@json($words)</script>
@endpush

@section('content')
    <h1 class="wm-title">{{ __('panel.insights') }}</h1>
    <div class="wm-dates">
        <nav class="wm-chips" aria-label="{{ __('panel.range') }}">
            @foreach (array_keys(StorePerformanceInsightsService::PERIODS) as $choice)
                <a href="{{ route('vendor.report.insights', ['period' => $choice]) }}" @if ($choice === $period) aria-current="true" @endif>{{ __("panel.range_$choice") }}</a>
            @endforeach
        </nav>
    </div>

    @if (!$orders)
        <section class="wh-card wh-calm"><img src="{{ \App\Support\VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.insights_none') }}</p></section>
    @else
        <section class="wh-card wm-list wh-first">
            <div class="wm-over"><h2>{{ __('panel.top_products') }}</h2><span class="wh-quiet">{{ __('panel.insights_of', ['orders' => $orders, 'sales' => $cash($insights['sales'])]) }}</span></div>
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.col_product') }}</th><th scope="col" class="wm-end">{{ __('panel.col_sold') }}</th><th scope="col">{{ __('panel.in_orders') }}</th><th scope="col" class="wm-end">{{ __('panel.item_sales') }}</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        @php($grew = $item['previous_quantity'] ? (int) round(100 * ($item['quantity'] - $item['previous_quantity']) / $item['previous_quantity']) : null)
                        @php($part = round(100 * $item['orders'] / $orders))
                        <tr>
                            <td><b>{{ $item['name'] }}</b>@if ($item['ordered_with'])<small>{{ __('panel.ordered_with', ['names' => implode(__('panel.comma'), $item['ordered_with'])]) }}</small>@endif</td>
                            <td class="wm-end" data-label="{{ __('panel.col_sold') }}">{{ $item['quantity'] }} <small class="{{ $grew === null || !$grew ? '' : ($grew > 0 ? 'wp-good' : 'wp-bad') }}">{{ $grew === null ? __('panel.item_new') : $sign($grew) }}</small></td>
                            <td data-label="{{ __('panel.in_orders') }}"><span class="wm-part"><i style="inline-size:{{ $part }}%"></i></span> {{ $part }}%</td>
                            <td class="wm-end" data-label="{{ __('panel.item_sales') }}"><b>{{ $cash($item['sales']) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="wh-quiet wm-foot">{{ __('panel.change_about', ['than' => $than]) }}</p>
        </section>

        @if ($slow)
            <section class="wh-card">
                <h2>{{ __('panel.slow_products') }}</h2>
                <ul class="wm-slow">
                    @foreach ($slow as $item)
                        <li><span><b>{{ $item['name'] }}</b><small>{{ $item['orders'] ? __('panel.slow_in', ['count' => $item['orders'], 'total' => $orders]) : __('panel.slow_never') }}</small></span>
                            @if ($canItems)<button type="button" class="wh-do" data-hide="{{ $item['item_id'] }}" data-name="{{ $item['name'] }}" data-url="{{ route('vendor.item.menu.status') }}">{{ __('panel.bulk_hide') }}</button>@endif</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="wh-card">
            <h2>{{ __('panel.when_orders') }}</h2>
            <p class="wh-quiet">{{ __('panel.when_busiest', ['day' => $dayName($peak[0]), 'time' => $time($peak[1]), 'count' => $few($average[$peak[0]][$peak[1]])]) }}</p>
            <div class="wm-scroll" tabindex="0" role="region" aria-label="{{ __('panel.when_orders') }}">
                <table class="wm-heat">
                    <thead><tr><td></td>@foreach ($open as $hour)<th scope="col">{{ $time($hour) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ([6, 0, 1, 2, 3, 4, 5] as $day)
                            <tr><th scope="row">{{ $dayName($day) }}</th>
                                @foreach ($open as $hour)
                                    @php($count = $average[$day][$hour])
                                    <td data-heat="{{ $count > 0 ? max(1, (int) ceil(5 * $count / $most)) : 0 }}" data-tip="{{ $words = __('panel.when_cell', ['day' => $dayName($day), 'time' => $time($hour), 'count' => $few($count)]) }}"><span class="wh-said">{{ $few($count) }}</span></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="wm-scale" aria-hidden="true">{{ __('panel.scale_quiet') }} @foreach (range(0, 5) as $heat)<i data-heat="{{ $heat }}"></i>@endforeach {{ __('panel.scale_busy') }}</p>
            @if ($quiet)
                @php($hours = ['from' => \App\Services\StoreIdeas::hour($quiet['from']), 'to' => \App\Services\StoreIdeas::hour($quiet['to'])])
                <div class="wm-need wm-idea"><p><b>{{ __('panel.insight_quiet', $hours) }}</b><span>{{ __('panel.insight_quiet_about') }}</span></p><a class="wh-do" href="{{ route('vendor.offer.index', ['add' => 'clock']) }}">{{ __('panel.idea_hours_do') }}</a></div>
            @endif
        </section>

        <div class="wm-half">
            <section class="wh-card">
                <h2>{{ __('panel.who_returns') }}</h2>
                @if ($people['total'])
                    <p class="wm-big"><b>{{ $share }}%</b> {{ __('panel.returning_of', ['count' => $people['returning'], 'total' => $people['total']]) }}</p>
                    <div class="wm-split" aria-hidden="true"><i style="inline-size:{{ $share }}%"></i><i></i></div>
                    <div class="wh-legend wm-legend"><span><i></i>{{ __('panel.returning') }} <b>{{ $people['returning'] }}</b></span><span><i></i>{{ __('panel.new_people') }} <b>{{ $people['new'] }}</b></span></div>
                    <dl class="wm-sum wm-small">
                        @if ($points !== null)<div><dt>{{ __('panel.returning_change') }}</dt><dd class="{{ $points > 0 ? 'wp-good' : ($points < 0 ? 'wp-bad' : '') }}">{{ __('panel.points', ['count' => ($points > 0 ? '+' : ($points < 0 ? '−' : '')) . abs($points)]) }}</dd></div>@endif
                        <div><dt>{{ __('panel.returning_sales') }}</dt><dd>{{ $cash($people['returning_sales']) }}</dd></div>
                        <div><dt>{{ __('panel.new_sales') }}</dt><dd>{{ $cash($people['new_sales']) }}</dd></div>
                        @if ($insights['guest_orders'])<div><dt>{{ __('panel.guest_orders') }}</dt><dd>{{ $insights['guest_orders'] }}</dd></div>@endif
                    </dl>
                    <p class="wh-quiet">{{ __('panel.returning_about') }}</p>
                @else
                    <p class="wm-none">{{ __('panel.returning_none') }}</p>
                @endif
            </section>
            <section class="wh-card">
                <h2>{{ __('panel.how_often') }}</h2>
                <ol class="wm-top5">
                    @foreach ($people['frequency'] as $i => $count)
                        <li><span>{{ __("panel.often_$i") }}</span><b>{{ $count }}</b><i style="inline-size:{{ round(100 * $count / max(1, ...$people['frequency'])) }}%"></i></li>
                    @endforeach
                </ol>
            </section>
            <section class="wh-card">
                <h2>{{ __('panel.regulars') }}</h2>
                <ul class="wm-slow">
                    @forelse ($insights['regulars'] as $one)
                        <li><span><b>{{ $one['name'] }}</b><small>@if ($one['favourite']){{ $one['favourite'] }} · @endif{{ __('panel.last_order', ['day' => StoreOrderBoard::day(Carbon::parse($one['last_order_at'], AppClock::timezone()))]) }}</small></span>
                            <span class="wm-end"><b>{{ $cash($one['sales']) }}</b><small>{{ __('panel.orders_count', ['count' => $one['orders']]) }}</small></span></li>
                    @empty
                        <li>{{ __('panel.returning_none') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif
@endsection
