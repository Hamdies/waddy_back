{{-- One order on the board of all stores. The words are made on the server, clocks included, and sent again when they change. --}}
@php use App\Support\VendorDesign; @endphp
<article class="wb-card ao-card @if ($o['help']) wb-late @endif" data-id="{{ $o['id'] }}" tabindex="0" aria-label="#{{ $o['id'] }}, {{ $o['store'] }}, {{ $o['time'] }}">
    <button type="button" class="wb-open" data-open tabindex="-1">
        <span class="wb-top"><b dir="ltr">#{{ $o['id'] }}</b><span class="wb-time" data-tone="{{ $o['tone'] }}">{{ $o['time'] }}</span></span>
        @if ($o['column'] === 'way')
            <span class="ao-way"><b dir="auto">{{ $o['rider'] ?? __('admin.own_riders') }}</b><span dir="auto">{{ $o['store'] }}</span></span>
            <span class="ao-pair"><span>{{ $o['zone'] }}</span><span>{{ $o['pay'] }}</span></span>
        @else
            <b class="ao-store" dir="auto">{{ $o['store'] }}</b>
            <span class="ao-pair"><span>{{ __('admin.pieces', ['count' => $o['pieces']]) }}</span><span>{{ $o['zone'] }}</span></span>
            <span class="ao-pair"><b>{{ $o['total'] }}</b><span>{{ $o['pay'] }}</span></span>
        @endif
    </button>
    @if ($o['column'] !== 'way')
        <div class="ao-rider @if ($o['needs_rider']) ao-miss @endif">{{ VendorDesign::icon($o['pickup'] ? 'bag' : 'rider') }}<span dir="auto">{{ $o['pickup'] ? __('panel.board_pickup') : ($o['rider'] ?? __($o['needs_rider'] ? 'admin.no_rider' : 'admin.own_riders')) }}</span></div>
    @endif
    @if ($o['do'] === 'give')
        <button type="button" class="wb-go" data-open="riders">{{ __('admin.give_rider') }}</button>
    @elseif ($o['do'] === 'call' && $o['phone'])
        <a class="wb-go ao-call" href="tel:{{ $o['phone'] }}">{{ __('admin.call_store') }}</a>
    @endif
</article>
