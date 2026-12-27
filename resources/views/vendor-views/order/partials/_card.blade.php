{{-- One order on the live board. Made on the server, so words, prices and names follow the page's language. --}}
@php use App\Support\VendorDesign; $shown = array_slice($o['lines'], 0, 6); @endphp
<article class="wb-card @if ($unseen) wb-fresh @endif" data-id="{{ $o['id'] }}" @if ($unseen) data-unseen @endif tabindex="0" aria-label="#{{ $o['id'] }}">
    <button type="button" class="wb-open" data-open tabindex="-1">
        <span class="wb-top">
            <b dir="ltr">#{{ $o['id'] }}</b>
            @if ($o['at'])
                <span class="wb-time">{{ __('panel.board_for', ['time' => $o['at']]) }}</span>
            @elseif ($o['due'])
                <span class="wb-time" data-due="{{ $o['due'] }}"></span>
            @elseif ($o['since'])
                <span class="wb-time" data-since="{{ $o['since'] }}" @if ($o['column'] === 'new') data-hurry @endif></span>
            @elseif ($o['arrives'])
                <span class="wb-time">{{ __('panel.board_arrives', ['time' => $o['arrives']]) }}</span>
            @endif
        </span>
        @foreach ($shown as $line)
            <span class="wb-line @if ($line['out']) wb-out @endif"><b>{{ $line['quantity'] }}×</b><span>{{ $line['name'] }}@if ($line['options'])<small>{{ implode(' · ', $line['options']) }}</small>@endif</span></span>
        @endforeach
        @if (count($o['lines']) > count($shown))
            <span class="wb-more">{{ __('panel.board_more', ['count' => count($o['lines']) - count($shown)]) }}</span>
        @endif
        @if ($o['prescription'])
            <span class="wb-more">{{ __('panel.board_prescription') }}</span>
        @endif
        @if ($o['note'])
            <span class="wb-note">{{ $o['note'] }}</span>
        @endif
        @foreach ($o['lines'] as $line)
            @if (in_array($line['out'], ['remove', 'cancel'], true))
                <span class="wb-note">{{ __('panel.board_answer_' . $line['out'], ['name' => $line['name']]) }}</span>
            @endif
        @endforeach
        <span class="wb-foot"><b>{{ $o['total'] }}</b><span>{{ __($o['cash'] ? 'panel.board_cash' : 'panel.board_paid') }} · {{ __($o['pickup'] ? 'panel.board_pickup' : 'panel.board_delivery') }}</span></span>
    </button>
    @if ($minutes)
        <div class="wb-minutes" role="group" aria-label="{{ __('panel.board_ready_in') }}">
            @foreach ($minutes['choices'] as $choice)
                <button type="button" data-minutes="{{ $choice }}" aria-pressed="{{ $choice === $minutes['chosen'] ? 'true' : 'false' }}">{{ __('panel.board_min', ['min' => $choice]) }}</button>
            @endforeach
        </div>
        @if ($minutes['usual'])
            <p class="wb-why">{{ __('panel.board_usual', ['min' => $minutes['chosen']]) }}</p>
        @endif
    @endif
    @if ($o['next'])
        <button type="button" class="wb-go" data-step="{{ $o['next'] }}" @if ($ask) data-ask @endif>{{ __($o['next'] === 'done' ? ($o['pickup'] ? 'panel.step_collected' : 'panel.step_delivered') : "panel.step_{$o['next']}") }}</button>
    @endif
    @if ($o['rider'] || $o['needs_rider'] || $o['code'])
        <div class="wb-rider">{{ VendorDesign::icon('rider') }}<span>{{ $o['rider'] ? $o['rider']['name'] : ($o['needs_rider'] ? __('panel.board_no_rider') : '') }}</span>
            @if ($o['code'])<span class="wb-code">{{ __('panel.board_code') }}<b dir="ltr">{{ $o['code'] }}</b></span>@endif
        </div>
    @endif
</article>
