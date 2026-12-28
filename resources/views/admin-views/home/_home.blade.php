{{-- What needs Waddy, today, the zones. Needs $needs, $today, $zones of HomeDesk. --}}
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $count = count($needs);
@endphp
<div id="ao-list" class="ah">
    <h1>{{ $count ? trans_choice('panel.needs', $count, ['count' => $count]) : __('panel.needs_none') }}</h1>
    <div @class(['wh-grid', 'ah-one' => !$today && !$zones])>
        <div class="wh-side">
            @if ($count)
                <ul class="wh-card wh-needs">
                    @foreach ($needs as $need)
                        <li data-key="{{ $need['key'] }}">
                            <span class="wh-round" data-tone="{{ $need['tone'] }}">{{ VendorDesign::icon($need['icon']) }}</span>
                            <p><b>{{ $need['title'] }}</b><span>{{ $need['about'] }}</span></p>
                            <div class="ah-do">
                                @foreach (array_filter([$need['more'], $need['do']]) as $do)
                                    @php $class = $do === $need['do'] ? 'wh-do' : 'wh-skip'; @endphp
                                    @if (isset($do['url']))
                                        <a class="{{ $class }}" href="{{ $do['url'] }}">{{ $do['text'] }}</a>
                                    @elseif (isset($do['call']))
                                        <a class="{{ $class }}" href="tel:{{ $do['call'] }}" title="{{ $do['call'] }}">{{ $do['text'] }}</a>
                                    @elseif (isset($do['open']))
                                        <a class="{{ $class }}" href="{{ route('admin.orders.show', $do['open']) }}" data-open="{{ $do['open'] }}" @if ($do['riders'] ?? false) data-riders @endif>{{ $do['text'] }}</a>
                                    @else
                                        <button type="button" class="{{ $class }}" data-act="{{ $do['act'] }}" data-body="{{ json_encode($do['body'] ?? new stdClass) }}" @isset($do['ask']) data-ask="{{ $do['ask'] }}" @endisset>{{ $do['text'] }}</button>
                                    @endif
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72"><p>{{ __('admin.needs_none_about') }}</p></div>
            @endif
            @includeWhen($today && $today['hours'], 'vendor-views.partials._hours', ['hours' => $today['hours'] ?? []])
        </div>
        @if ($today || $zones)
            <div class="wh-side">
                @if ($today)
                    @php
                        [$now, $before] = [$today['now'], $today['before']];
                        $more = $before['sales'] > 0 ? (int) round(($now['sales'] - $before['sales']) / $before['sales'] * 100) : null;
                    @endphp
                    <section class="wh-card wh-today">
                        <h2>{{ __($today['sales'] ? 'panel.sales_today' : 'panel.period_today') }}</h2>
                        @if ($today['sales'])
                            <strong>{{ StoreOrderBoard::money($now['sales']) }}</strong>
                            <p>{{ match (true) {
                                $more === null => __($now['sales'] > 0 ? 'admin.sales_first' : 'panel.sales_none'),
                                $more === 0 => __('panel.sales_same'),
                                default => __($more > 0 ? 'admin.sales_more' : 'admin.sales_less', ['pct' => abs($more)]),
                            } }}</p>
                        @endif
                        <dl>
                            <div><dd>{{ number_format($now['orders']) }}</dd><dt>{{ __('admin.today_orders') }}</dt><small>{{ __('panel.today_before', ['count' => number_format($before['orders'])]) }}</small></div>
                            <div><dd>{{ $now['minutes'] === null ? '–' : __('panel.board_min', ['min' => $now['minutes']]) }}</dd><dt>{{ __('admin.today_arrive') }}</dt>@if ($before['minutes'] !== null)<small>{{ __('panel.today_before', ['count' => $before['minutes']]) }}</small>@endif</div>
                            <div><dd>{{ number_format($now['canceled']) }}</dd><dt>{{ __('panel.today_canceled') }}</dt><small>{{ __('panel.today_before', ['count' => number_format($before['canceled'])]) }}</small></div>
                        </dl>
                    </section>
                @endif
                @if ($zones)
                    <section class="wh-card">
                        <h2>{{ __('admin.zones_now') }}</h2>
                        <ul class="ah-zones">
                            @foreach ($zones as $zone)
                                <li><p><b dir="auto">{{ $zone['name'] }}</b><small>{{ __('admin.zone_line', ['orders' => $zone['orders'], 'free' => $zone['free'], 'riders' => $zone['riders']]) }}</small></p>
                                    <span data-tone="{{ $zone['full'] ? 'bad' : ($zone['orders'] && !$zone['free'] ? 'warm' : '') }}">{{ __('admin.zone_' . match (true) {
                                        $zone['full'] => 'full',
                                        !$zone['riders'] => 'empty',
                                        $zone['orders'] && !$zone['free'] => 'busy',
                                        default => 'calm',
                                    }) }}</span></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif
    </div>
</div>
