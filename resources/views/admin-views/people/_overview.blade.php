@php
    use App\Support\AdminAccess;
    use App\Services\StoreOrderBoard;
    use App\Services\AdminPanel\OrderBoard;
    $percent = fn (int $part) => $numbers['orders'] ? round($part * 100 / $numbers['orders']) . '%' : '–';
@endphp
@if ($numbers['tips'])
    <div class="ao-tips">@foreach ($numbers['tips'] as $tip)<div class="ao-tip" data-tone="{{ $tip['tone'] }}">{{ $icon('warn') }}<p><b>{{ $tip['title'] }}</b><span>{{ $tip['about'] }}</span></p></div>@endforeach</div>
@endif
<div class="wm-tiles">
    <section class="wh-card wh-today"><h2>{{ __('admin.cust_orders') }}</h2><strong>{{ number_format($numbers['orders']) }}</strong><small>{{ $numbers['orders'] ? __('admin.num_orders_about', ['done' => $percent($numbers['delivered']), 'gone' => $percent($numbers['canceled'])]) : __('admin.cust_no_orders') }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.cust_spent') }}</h2><strong>{{ $cash($numbers['spent']) }}</strong><small>{{ $numbers['delivered'] ? __('admin.cust_usual', ['amount' => $cash($numbers['spent'] / $numbers['delivered'])]) : __('admin.cust_spent_about') }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.cust_has') }}</h2><strong>{{ $cash($user->wallet_balance) }}</strong><small><a class="wm-a" href="{{ route('admin.people.customer', [$user->id, 'wallet']) }}">{{ __('admin.cust_wallet_see') }}</a></small></section>
    <section class="wh-card"><h2>{{ __('admin.cust_level') }}</h2><strong>{{ (int) $user->level }}</strong><small>{{ __('admin.cust_xp', ['count' => number_format((int) $user->total_xp)]) }}@if ($points) · {{ __('admin.cust_points', ['count' => number_format((int) $user->loyalty_point)]) }}@endif</small></section>
</div>
<div class="as-two">
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.latest_orders') }}</h2>
            @if ($numbers['latest']->isEmpty())
                <p class="wm-none">{{ __('admin.cust_no_orders') }}</p>
            @else
                <ul class="wm-slow">@foreach ($numbers['latest'] as $order)
                    <li><span>@if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@else<bdi>#{{ $order->id }}</bdi>@endif<small><bdi>{{ $order->store?->name ?? '–' }}</bdi> · {{ StoreOrderBoard::day($order->created_at) }} · {{ $state($order->order_status) }}</small></span><b class="wm-end">{{ $cash($order->order_amount) }}</b></li>
                @endforeach</ul>
            @endif
        </section>
        @if ($numbers['refunds']->isNotEmpty())
            <section class="wh-card"><h2>{{ __('admin.cust_refunds') }}</h2>
                <ul class="wm-slow">@foreach ($numbers['refunds'] as $refund)
                    <li><span>@if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $refund->order_id) }}"><bdi>#{{ $refund->order_id }}</bdi></a>@else<bdi>#{{ $refund->order_id }}</bdi>@endif<small>{{ StoreOrderBoard::day($refund->created_at) }}@if ($refund->customer_reason) · <bdi>{{ $refund->customer_reason }}</bdi>@endif</small></span><b class="wm-end">{{ $cash($refund->refund_amount) }}</b></li>
                @endforeach</ul>
            </section>
        @endif
    </div>
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.cust_more') }}</h2>
            <nav class="as-links" aria-label="{{ __('admin.cust_more') }}">
                @foreach (array_filter([
                    'reviews' => AdminAccess::can('admin.reviews.index') && $user->phone ? route('admin.reviews.index', ['q' => $user->phone]) : null,
                    'chats' => AdminAccess::can('admin.message.list') ? route('admin.message.list', ['show' => 'all', 'who' => 'customer', 'q' => $user->phone ?: $name]) : null,
                    'xp' => AdminAccess::can('admin.users.customer.xp.users.detail') ? route('admin.users.customer.xp.users.detail', $user->id) : null,
                ]) as $link => $url)<a href="{{ $url }}">{{ __("admin.cust_link_$link") }}{{ $icon('down') }}</a>@endforeach
            </nav>
        </section>
        <section class="wh-card"><h2>{{ __('admin.cust_addresses') }}</h2>
            @if ($numbers['addresses']->isEmpty())
                <p class="wm-none">{{ __('admin.cust_no_addresses') }}</p>
            @else
                <ul class="wm-slow">@foreach ($numbers['addresses'] as $address)
                    <li><span><b dir="auto">{{ __(in_array(strtolower((string) $address->address_type), ['home', 'office'], true) ? 'admin.addr_' . strtolower($address->address_type) : 'admin.addr_other') }}</b><small dir="auto">{{ implode('، ', array_filter([$address->address, $address->road ? __('admin.addr_road', ['name' => $address->road]) : null, $address->house ? __('admin.addr_house', ['name' => $address->house]) : null, $address->floor ? __('admin.addr_floor', ['name' => $address->floor]) : null])) }}</small></span>
                        @if (is_numeric($address->latitude) && is_numeric($address->longitude))<a class="wm-a wm-end" href="https://www.google.com/maps?q={{ (float) $address->latitude }},{{ (float) $address->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('admin.app_map') }}</a>@endif</li>
                @endforeach</ul>
            @endif
        </section>
        @if ($numbers['by'] || $numbers['brought'])
            <section class="wh-card"><h2>{{ __('admin.cust_friends') }}</h2>
                @if ($numbers['by'])<p class="wm-none">{{ __('admin.cust_came_by') }} <bdi>{{ OrderBoard::name($numbers['by']) }}</bdi></p>@endif
                @if ($numbers['brought'])<p class="wm-none">{{ trans_choice('admin.cust_brought', $numbers['brought'], ['count' => $numbers['brought']]) }}</p>@endif
            </section>
        @endif
    </div>
</div>
