{{-- Orders by hour, today and yesterday. For the store's Home and the admin's. Needs $hours of StoreHome::hours(). --}}
@php
    $top = max(1, ...array_column($hours, 'today'), ...array_column($hours, 'yesterday'));
@endphp
<section class="wh-card">
    <div class="wh-row">
        <h2>{{ __('panel.by_hour') }}</h2>
        <div class="wh-legend"><span><i></i>{{ __('panel.period_today') }}</span><span><i></i>{{ __('panel.yesterday') }}</span></div>
    </div>
    <ul class="wh-bars">
        @foreach ($hours as $hour)
            <li title="{{ $words = $hour['today'] === null ? __('panel.by_hour_later', ['hour' => $hour['hour'], 'before' => $hour['yesterday']]) : __('panel.by_hour_one', ['hour' => $hour['hour'], 'today' => $hour['today'], 'before' => $hour['yesterday']]) }}">
                <span class="wh-said">{{ $words }}</span>
                <span class="wh-pair" aria-hidden="true"><i style="height:{{ round(100 * $hour['today'] / $top, 1) }}%"></i><i style="height:{{ round(100 * $hour['yesterday'] / $top, 1) }}%"></i></span>
                <small aria-hidden="true">{{ $hour['short'] }}</small>
            </li>
        @endforeach
    </ul>
</section>
