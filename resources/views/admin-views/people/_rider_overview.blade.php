@php
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\RiderDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    $held = RiderDesk::held($rider);
@endphp
@if ($numbers['tips'])
    <div class="ao-tips">@foreach ($numbers['tips'] as $tip)<div class="ao-tip" data-tone="{{ $tip['tone'] }}">{{ $icon('warn') }}<p><b>{{ $tip['title'] }}</b><span>{{ $tip['about'] }}</span></p></div>@endforeach</div>
@endif
<div class="wm-tiles">
    <section class="wh-card wh-today"><h2>{{ __('admin.rd_today') }}</h2><strong>{{ number_format($numbers['today']) }}</strong><small>{{ __($rider->earning ? 'admin.rd_today_earned' : 'admin.rd_today_fees', ['amount' => $cash($numbers['fees'])]) }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.rd_month') }}</h2><strong>{{ number_format($numbers['month']) }}</strong><small>{{ $numbers['minutes'] !== null ? trans_choice('admin.rd_minutes', $numbers['minutes'], ['count' => $numbers['minutes']]) : __('admin.rd_minutes_none') }}@if ($numbers['taken'] !== null) · {{ __('admin.rd_taken', ['percent' => $numbers['taken']]) }}@endif</small></section>
    <section class="wh-card"><h2>{{ __('admin.col_rating') }}</h2><strong>{{ $numbers['rating'] ? number_format($numbers['rating'][0], 1) : '–' }}</strong><small>@if ($numbers['rating'])<a class="wm-a" href="{{ route('admin.people.rider', [$rider->id, 'reviews']) }}">{{ __('panel.reviews_of', ['count' => number_format($numbers['rating'][1])]) }}</a>@else{{ __('admin.rd_no_reviews') }}@endif</small></section>
    <section class="wh-card"><h2>{{ __('admin.rd_cash') }}</h2><strong @class(['ao-red' => $numbers['over']])>{{ $cash($numbers['cash']) }}</strong><small>@if ($numbers['limit'] !== null){{ __('admin.rd_limit', ['amount' => StoreOrderBoard::money($numbers['limit'])]) }}@else{{ __('admin.rd_cash_about') }}@endif</small></section>
</div>
<div class="as-two">
    <div class="as-side">
        @foreach (['running' => 'admin.rd_running', 'latest' => 'admin.latest_orders'] as $list => $title)
            @continue($list === 'running' && $numbers['running']->isEmpty())
            <section class="wh-card"><h2>{{ __($title) }}</h2>
                @if ($numbers[$list]->isEmpty())
                    <p class="wm-none">{{ __('admin.rd_no_orders') }}</p>
                @else
                    <ul class="wm-slow">@foreach ($numbers[$list] as $order)
                        <li><span>@if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@else<bdi>#{{ $order->id }}</bdi>@endif<small><bdi>{{ $order->store?->name ?? '–' }}</bdi> · {{ $list === 'running' ? OrderBoard::ago($order->created_at) : StoreOrderBoard::day($order->created_at) }} · {{ $state($order->order_status) }}</small></span><b class="wm-end">{{ $cash($order->order_amount) }}</b></li>
                    @endforeach</ul>
                @endif
            </section>
        @endforeach
    </div>
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.rd_where') }}</h2>
            <dl class="mo-parts">
                <div><dt>{{ __('admin.col_zone') }}</dt><dd><bdi>{{ $rider->zone?->display_name ?: ($rider->zone?->name ?? '–') }}</bdi></dd></div>
                <div><dt>{{ __('admin.rd_vehicle') }}</dt><dd><bdi>{{ $rider->vehicle?->type ?? '–' }}</bdi></dd></div>
                <div><dt>{{ __('admin.rd_last_place') }}</dt><dd>@if ($numbers['at'])<a class="wm-a" href="https://www.google.com/maps?q={{ (float) $numbers['at']->latitude }},{{ (float) $numbers['at']->longitude }}" target="_blank" rel="noopener noreferrer">{{ OrderBoard::ago($numbers['at']->created_at ?? $numbers['at']->time) }}</a>@else–@endif</dd></div>
            </dl>
        </section>
        <section class="wh-card"><h2>{{ __('admin.rd_tab_money') }}</h2>
            <dl class="mo-parts">
                <div><dt>{{ __('admin.rd_hand_over') }}</dt><dd>{{ $cash($held['cash']) }}</dd></div>
                <div><dt>{{ __('admin.rd_owed') }}</dt><dd>{{ $cash(max(0, $held['free'] + $held['cash'])) }}</dd></div>
            </dl>
            <nav class="as-links" aria-label="{{ __('admin.rd_tab_money') }}">
                @foreach (array_filter([
                    'moves' => route('admin.people.rider', [$rider->id, 'money']),
                    'cash' => $held['cash'] > 0 && AdminAccess::can('admin.money.cash') ? route('admin.money.cash', ['who' => 'rider', 'q' => $rider->phone]) : null,
                    'payouts' => $held['free'] > 0 && AdminAccess::can('admin.money.payouts') ? route('admin.money.payouts', ['who' => 'rider', 'q' => $rider->phone]) : null,
                ]) as $link => $url)<a href="{{ $url }}">{{ __("admin.rd_link_$link") }}{{ $icon('down') }}</a>@endforeach
            </nav>
        </section>
    </div>
</div>
