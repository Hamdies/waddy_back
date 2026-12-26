{{-- The number of orders in each state. Needs $data. --}}
@php
    use App\Support\VendorDesign;
    $now = [['confirmed', 'orders', 'wd-new-bg', 'confirmed'], ['cooking', 'clock', 'wd-warm', 'cooking'], ['ready_for_delivery', 'bag', '', 'ready'], ['item_on_the_way', 'rider', '', 'on_the_way']];
    $rest = [['delivered', 'check', 'wd-new-bg', 'delivered'], ['refunded', 'money', 'wd-bad', 'refunded'], ['scheduled', 'calendar', '', 'scheduled'], ['all', 'doc', '', 'all']];
@endphp
@foreach ($now as [$state, $icon, $tone, $name])
    <a class="wd-tile @if ($state === 'confirmed' && $data[$state]) wd-busy @endif" href="{{ route('vendor.order.list', [$state]) }}">
        <span class="wd-round {{ $tone }}">{{ VendorDesign::icon($icon) }}</span>
        <b data-wd-number>{{ $data[$state] }}</b>
        <span>{{ __("panel.orders_$name") }}</span>
    </a>
@endforeach
@foreach ($rest as [$state, $icon, $tone, $name])
    <a class="wd-tile wd-slim" href="{{ route('vendor.order.list', [$state]) }}">
        <span class="wd-round {{ $tone }}">{{ VendorDesign::icon($icon) }}</span>
        <b data-wd-number>{{ $data[$state] }}</b>
        <span>{{ __("panel.orders_$name") }}</span>
    </a>
@endforeach
