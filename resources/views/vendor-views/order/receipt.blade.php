{{-- The paper that goes with an order: 80 mm wide, black on white, printed from the live board without opening a page. --}}
@php
    use App\Services\StoreOrderBoard;
    $place = $o['address'];
@endphp
<!DOCTYPE html>
<html dir="{{ session('vendor_site_direction', 'ltr') }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>#{{ $o['id'] }}</title>
    <style>
        @page { margin: 4mm; }
        body { max-width: 72mm; margin: 0 auto; color: #000; font: 13px/1.4 Alexandria, Tahoma, Arial, sans-serif; }
        h1, p { margin: 0; text-align: center; }
        h1 { font-size: 17px; }
        .number { margin: 6px 0; font-size: 26px; font-weight: 800; }
        hr { border: 0; border-top: 1px dashed #000; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 3px 0; vertical-align: top; overflow-wrap: anywhere; }
        td:first-child { width: 26px; font-weight: 800; }
        td:last-child { text-align: end; white-space: nowrap; }
        .bill td:first-child { width: auto; font-weight: 400; }
        small { display: block; }
        .note { margin: 6px 0; padding: 6px; border: 2px solid #000; text-align: start; font-weight: 700; }
        .total td { font-size: 17px; font-weight: 800 !important; }
        .who { text-align: start; }
    </style>
</head>
<body>
    <h1>{{ $store->name }}</h1>
    <p>{{ $store->address }}</p>
    <p class="number"><bdi>#{{ $o['id'] }}</bdi></p>
    <p>{{ StoreOrderBoard::clock($order->created_at) }} · {{ __($o['pickup'] ? 'panel.board_pickup' : 'panel.board_delivery') }}</p>
    @if ($o['at'])<p><b>{{ __('panel.board_for', ['time' => $o['at']]) }}</b></p>@endif
    <hr>
    <table>
        @foreach ($o['lines'] as $line)
            <tr><td>{{ $line['quantity'] }}×</td><td>{{ $line['name'] }}@foreach ($line['options'] as $option)<small>{{ $option }}</small>@endforeach</td><td>{{ StoreOrderBoard::money($line['sum'] + $line['addons']) }}</td></tr>
        @endforeach
    </table>
    @if ($o['note'])<p class="note">{{ $o['note'] }}</p>@endif
    @if ($order->cutlery)<p class="note">{{ __('panel.board_cutlery') }}</p>@endif
    <hr>
    <table class="bill">
        @foreach ($bill as $name => $amount)
            <tr><td>{{ __("panel.bill_$name") }}</td><td>{{ StoreOrderBoard::money($amount) }}</td></tr>
        @endforeach
        <tr class="total"><td>{{ __('panel.bill_total') }}</td><td>{{ $o['total'] }}</td></tr>
        <tr><td>{{ __($o['cash'] ? 'panel.board_take' : 'panel.board_paid') }}</td><td>{{ $o['cash'] }}</td></tr>
    </table>
    <hr>
    <p class="who"><b>{{ $o['customer'] }}</b> <bdi>{{ $o['phone'] }}</bdi></p>
    @if (!$o['pickup'])<p class="who">{{ implode(__('panel.comma'), array_filter([$place['address'] ?? null, $place['road'] ?? null, $place['house'] ?? null, $place['floor'] ?? null])) }}</p>@endif
    @if (request()->boolean('print'))<script>addEventListener('load', () => print());</script>@endif
</body>
</html>
