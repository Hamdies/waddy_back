{{-- One order at the side of the board or a list (AD-2). --}}
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
<div class="wb-panel ao" data-order="{{ $order->id }}" data-seen="{{ $order->order_status }}">
    <header>
        <h2 dir="ltr" tabindex="-1" autofocus>#{{ $order->id }}</h2>
        <span class="wb-time" data-tone="{{ $running ? $card['tone'] : '' }}">{{ $running && $card['time'] ? $card['time'] : ($state ? __("panel.state_$state") : translate($order->order_status)) }}</span>
        <button type="button" class="wb-square" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button>
    </header>
    @include('admin-views.orders._people')
    @include('admin-views.orders._asked')
    @if ($o['note'])<p class="wb-note" dir="auto">{{ $o['note'] }}</p>@endif
    @if ($order->delivery_instruction)<p class="wb-note" dir="auto">{{ $order->delivery_instruction }}</p>@endif
    <section>
        <h3>{{ __('panel.bill_items') }}</h3>
        <ul class="ao-bill">
            @foreach ($o['lines'] as $line)<li @class(['ao-out' => $line['out']])><span dir="auto">{{ $line['quantity'] }}× {{ $line['name'] }}@if ($line['options'])<small>{{ implode(' · ', $line['options']) }}</small>@endif @if ($line['out'])<em>{{ __('panel.board_answer_' . $line['out'], ['name' => $line['name']]) }}</em>@endif</span><b>{{ StoreOrderBoard::money($line['sum'] + $line['addons']) }}</b></li>@endforeach
            @foreach (array_diff_key($bill, ['items' => 1]) as $name => $amount)<li><span>{{ __("panel.bill_$name") }}</span><b>{{ StoreOrderBoard::money($amount) }}</b></li>@endforeach
            <li class="ao-total"><span>{{ __('panel.bill_total') }} · {{ $card['pay'] }}</span><b>{{ $o['total'] }}</b></li>
        </ul>
    </section>
    <section><h3>{{ __('panel.order_steps') }}</h3>@include('admin-views.orders._history')</section>
    <p class="ao-links"><a class="wm-a" href="{{ route('admin.orders.show', $order->id) }}">{{ __('panel.board_all') }}</a><button type="button" class="wm-a" data-print="{{ route('admin.orders.receipt', ['id' => $order->id, 'print' => 1]) }}">{{ __('panel.print') }}</button>@if ($may && $running)<button type="button" class="wm-a" data-show="ao-set">{{ __('admin.set_step') }}</button>@endif</p>
    <footer>@include('admin-views.orders._steps')</footer>
</div>
