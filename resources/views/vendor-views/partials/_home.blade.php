{{-- Home (RD-2): what needs the store, today, the next hours. Asked for again while the page is open. Needs $needs, $today, $next, $sold. --}}
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $count = count($needs);
@endphp
<h1>{{ $count ? trans_choice('panel.needs', $count, ['count' => $count]) : __('panel.needs_none') }}</h1>
<div class="wh-grid">
    <div class="wh-side">
        @if ($count)
            <ul class="wh-card wh-needs">
                @foreach ($needs as $need)
                    <li data-key="{{ $need['key'] }}">
                        <span class="wh-round" data-tone="{{ $need['tone'] }}">{{ VendorDesign::icon($need['icon']) }}</span>
                        <p><b>{{ $need['title'] }}</b><span>{{ $need['about'] }}</span></p>
                        @isset($need['skip'])<button type="button" class="wh-skip" data-skip="{{ $need['skip'] }}">{{ __('panel.need_skip') }}</button>@endisset
                        @if (isset($need['url']))
                            <a class="wh-do" href="{{ $need['url'] }}">{{ $need['button'] }}</a>
                        @elseif (isset($need['status']))
                            <button type="button" class="wh-do" data-wd-status="{{ $need['status'] }}">{{ $need['button'] }}</button>
                        @elseif (isset($need['switch']))
                            <button type="button" class="wh-do" data-switch="{{ $need['switch'] }}">{{ $need['button'] }}</button>
                        @elseif (isset($need['alert']))
                            <button type="button" class="wh-do" data-alert="{{ $need['alert'] }}">{{ $need['button'] }}</button>
                        @elseif (isset($need['review']))
                            <button type="button" class="wh-do" data-review='@json($need['review'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>{{ $need['button'] }}</button>
                        @elseif (isset($need['upload']))
                            <button type="button" class="wh-do" data-paper="{{ $need['upload']['type'] }}" data-name="{{ $need['upload']['name'] }}">{{ $need['button'] }}</button>
                        @endif
                    </li>
                @endforeach
                {{-- The most urgent six; the rest after a press. --}}
                @if ($count > 7)
                    <li class="wh-rest"><button type="button" data-all>{{ __('panel.needs_all', ['count' => $count]) }}</button></li>
                @endif
            </ul>
        @else
            <div class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72"><p>{{ __('panel.needs_none_about') }}</p></div>
        @endif

        @if ($today && $today['hours'])
            @php
                $top = max(1, ...array_column($today['hours'], 'today'), ...array_column($today['hours'], 'yesterday'));
            @endphp
            <section class="wh-card">
                <div class="wh-row">
                    <h2>{{ __('panel.by_hour') }}</h2>
                    <div class="wh-legend"><span><i></i>{{ __('panel.period_today') }}</span><span><i></i>{{ __('panel.yesterday') }}</span></div>
                </div>
                <ul class="wh-bars">
                    @foreach ($today['hours'] as $hour)
                        <li title="{{ $words = $hour['today'] === null ? __('panel.by_hour_later', ['hour' => $hour['hour'], 'before' => $hour['yesterday']]) : __('panel.by_hour_one', ['hour' => $hour['hour'], 'today' => $hour['today'], 'before' => $hour['yesterday']]) }}">
                            <span class="wh-said">{{ $words }}</span>
                            <span class="wh-pair" aria-hidden="true"><i style="height:{{ round(100 * $hour['today'] / $top, 1) }}%"></i><i style="height:{{ round(100 * $hour['yesterday'] / $top, 1) }}%"></i></span>
                            <small aria-hidden="true">{{ $hour['short'] }}</small>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <div class="wh-side">
        @if ($today)
            @php
                [$now, $before] = [$today['now'], $today['before']];
                $more = round($now['sales'] - $before['sales'], 2);
            @endphp
            <section class="wh-card wh-today">
                <h2>{{ __('panel.sales_today') }}</h2>
                <strong>{{ StoreOrderBoard::money($now['sales']) }}</strong>
                <p>{{ !$now['orders'] && !$before['orders'] ? __('panel.sales_none') : ($more == 0 ? __('panel.sales_same') : __($more > 0 ? 'panel.sales_more' : 'panel.sales_less', ['amount' => StoreOrderBoard::money(abs($more))])) }}</p>
                <dl>
                    <div><dd>{{ number_format($now['orders']) }}</dd><dt>{{ __('panel.today_orders') }}</dt><small>{{ __('panel.today_before', ['count' => number_format($before['orders'])]) }}</small></div>
                    <div><dd>{{ $now['prep'] === null ? '–' : __('panel.board_min', ['min' => round($now['prep'])]) }}</dd><dt>{{ __('panel.today_prep') }}</dt>@if ($before['prep'] !== null)<small>{{ __('panel.today_before', ['count' => round($before['prep'])]) }}</small>@endif</div>
                    <div><dd>{{ number_format($now['canceled']) }}</dd><dt>{{ __('panel.today_canceled') }}</dt><small>{{ __('panel.today_before', ['count' => number_format($before['canceled'])]) }}</small></div>
                </dl>
            </section>
        @endif

        <section class="wh-card">
            <h2>{{ __('panel.next_hours') }}</h2>
            @if ($next)
                <ul class="wh-next">
                    @foreach ($next as $row)
                        <li><b>{{ $row['when'] }}</b>@if ($row['url'])<a href="{{ $row['url'] }}">{{ $row['text'] }}</a>@else<span>{{ $row['text'] }}</span>@endif</li>
                    @endforeach
                </ul>
            @else
                <p class="wh-quiet">{{ __('panel.next_none') }}</p>
            @endif
        </section>

        @if ($sold->isNotEmpty())
            <section class="wh-card">
                <h2>{{ __('panel.best_sellers') }}</h2>
                <ul class="wh-goods">
                    @foreach ($sold as $item)
                        <li><a href="{{ route('vendor.item.view', $item['id']) }}"><img src="{{ $item['thumb'] ?? $item['image'] }}" alt="" width="44" height="44" loading="lazy" data-spare="{{ VendorDesign::asset('w-pale.png') }}"><span>{{ $item['name'] }}</span><small>{{ __('panel.sold', ['count' => number_format($item['sold'])]) }}</small></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
