{{-- What stands in the way, who is part of it, and the riders to choose from. For the side panel and the page. --}}
@php
    $place = $o['address'];
    $where = array_filter([$place['address'] ?? null, $place['road'] ?? null ? __('panel.road', ['at' => $place['road']]) : null, $place['house'] ?? null ? __('panel.house', ['at' => $place['house']]) : null, $place['floor'] ?? null ? __('panel.floor', ['at' => $place['floor']]) : null]);
    $map = !$o['pickup'] && is_numeric($place['latitude'] ?? null) && is_numeric($place['longitude'] ?? null) ? "https://maps.google.com/?q={$place['latitude']},{$place['longitude']}" : null;
@endphp
@php
    // The chat with support, for those who may answer there.
    $write = \App\Support\AdminAccess::can('admin.message.with') ? fn (string $kind, $id, ?string $name) => $id ? '<a class="wb-plain ao-write" href="' . e(route('admin.message.with', [$kind, $id])) . '" title="' . e(__('admin.chat_write', ['name' => $name])) . '" aria-label="' . e(__('admin.chat_write', ['name' => $name])) . '">' . $icon('chat') . '</a>' : '' : fn () => '';
@endphp
@if ($hint)
    <div class="ao-hint">
        {{ $icon('tip') }}<p><b>{{ $hint['title'] }}</b><span>{{ $hint['about'] }}</span></p>
        @if ($hint['do'] === 'give')
            <button type="button" class="wb-plain" data-act="{{ route('admin.orders.give', $order->id) }}" data-body="{{ json_encode(['rider' => $hint['rider']]) }}">{{ __('admin.give') }}</button>
        @elseif ($hint['do'])
            <button type="button" class="wb-plain" data-act="{{ route('admin.orders.pause', $order->store_id) }}" data-body="{{ json_encode(['open' => $hint['do'] === 'pause' ? 0 : 1]) }}">{{ __($hint['do'] === 'pause' ? 'admin.pause_store' : 'admin.open_store') }}</button>
        @endif
    </div>
@endif
<ul class="ao-people">
    <li><i>{{ $icon('store') }}</i>
        <div><b dir="auto">{{ $order->store->name }}</b><small>{{ implode(' · ', array_filter([\Illuminate\Support\Facades\Lang::has("admin.kind_$card[kind]") ? __("admin.kind_$card[kind]") : null, $card['zone']])) }}</small></div>
        {!! $write('store', $order->store->vendor_id, $order->store->name) !!}
        @if ($order->store->phone)<a class="wb-plain" href="tel:{{ $order->store->phone }}" title="{{ $order->store->phone }}" aria-label="{{ __('panel.call') }}: {{ $order->store->name }}">{{ __('panel.call') }}</a>@endif</li>
    <li><i>{{ $icon('people') }}</i>
        <div><b dir="auto">{{ $o['customer'] ?: __('panel.board_guest') }}</b><small>@if ($o['pickup']){{ __('panel.board_pickup') }}@else {!! implode(e(__('panel.comma')), array_map(fn ($part) => '<bdi>' . e($part) . '</bdi>', $where)) !!} @endif</small>
            @if ($visits !== null)<small>{{ $visits === 0 ? __('admin.first_order') : __('admin.visits', ['count' => $visits]) }}</small>@endif
            <span class="ao-links">
                @if ($map)<a class="wm-a" href="{{ $map }}" target="_blank" rel="noopener">{{ __('panel.order_map') }}</a>@endif
                @if ($may && $running)<button type="button" class="wm-a" data-show="ao-address">{{ __('admin.address_edit') }}</button>@endif
            </span></div>
        {!! $write('customer', $order->is_guest ? null : $order->user_id, $o['customer']) !!}
        @if ($o['phone'])<a class="wb-plain" href="tel:{{ $o['phone'] }}" title="{{ $o['phone'] }}" aria-label="{{ __('panel.call') }}: {{ $o['customer'] ?: __('panel.board_guest') }}">{{ __('panel.call') }}</a>@endif</li>
    @if (!$o['pickup'])
        <li><i @class(['ao-miss' => $card['needs_rider']])>{{ $icon('rider') }}</i>
            <div><b dir="auto">{{ $o['rider']['name'] ?? __($order->store->sub_self_delivery ? 'admin.own_riders' : 'admin.no_rider') }}</b>@if ($riderNews)<small>{{ $riderNews }}</small>@endif</div>
            {!! $write('rider', $order->delivery_man_id, $o['rider']['name'] ?? '') !!}
            @if ($o['rider']['phone'] ?? null)<a class="wb-plain" href="tel:{{ $o['rider']['phone'] }}" title="{{ $o['rider']['phone'] }}" aria-label="{{ __('panel.call') }}: {{ $o['rider']['name'] }}">{{ __('panel.call') }}</a>@endif
            @if ($riders !== null)<button type="button" class="wb-plain" data-show="ao-riders">{{ __($o['rider'] ? 'admin.change' : 'admin.choose') }}</button>@endif</li>
    @endif
</ul>
@if ($may && $running)
    <form class="wb-ask" id="ao-address" data-act="{{ route('admin.orders.address', $order->id) }}" hidden>
        <div class="ao-two">
            <label>{{ __('admin.name') }}<input name="contact_person_name" value="{{ $o['customer'] }}" maxlength="100" required></label>
            <label>{{ __('admin.phone') }}<input name="contact_person_number" type="tel" dir="ltr" value="{{ $o['phone'] }}" maxlength="30" required></label>
        </div>
        @if (!$o['pickup'])
            <label>{{ __('admin.address') }}<input name="address" value="{{ $place['address'] ?? '' }}" maxlength="300"></label>
            <div class="ao-two ao-three">@foreach (['road', 'house', 'floor'] as $part)<label>{{ __("admin.$part") }}<input name="{{ $part }}" value="{{ $place[$part] ?? '' }}" maxlength="100"></label>@endforeach</div>
            <small>{{ __('admin.address_same') }}</small>
        @endif
        <p class="ao-wrong" role="alert" hidden></p>
        <button class="wb-go">{{ __('panel.save') }}</button>
    </form>
@endif
@if ($riders !== null)
    <div class="ao-riders" id="ao-riders" hidden>
        <h3>{{ __('admin.near') }}</h3>
        @forelse ($riders as $at => $rider)
            <div><p><b dir="auto">{{ $rider['name'] }}</b><small>{{ $rider['about'] }}</small></p>
                <button type="button" class="{{ $at === 0 && $rider['may'] ? 'wb-go' : 'wb-plain' }}" data-act="{{ route('admin.orders.give', $order->id) }}" data-body="{{ json_encode(['rider' => $rider['id']]) }}" aria-label="{{ __('admin.give') }}: {{ $rider['name'] }}" @disabled(!$rider['may'])>{{ __('admin.give') }}</button></div>
        @empty
            <p>{{ __('admin.near_none') }}</p>
        @endforelse
    </div>
@endif
