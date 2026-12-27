{{-- One order at the side of the live board. --}}
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $place = $o['address'];
    $where = array_filter([$place['address'] ?? null, $place['road'] ?? null ? __('panel.road', ['at' => $place['road']]) : null, $place['house'] ?? null ? __('panel.house', ['at' => $place['house']]) : null, $place['floor'] ?? null ? __('panel.floor', ['at' => $place['floor']]) : null]);
    $askOnDone = $o['next'] === 'done' && ($needsCode || $o['cash']);
@endphp
<div class="wb-panel" data-id="{{ $o['id'] }}">
    <header>
        <h2 dir="ltr" tabindex="-1" autofocus>#{{ $o['id'] }}</h2>
        <span class="wb-time">{{ __('panel.board_' . ($o['column'] ?? 'over')) }}</span>
        <button type="button" class="wb-square" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button>
    </header>

    <div class="wb-who">
        <div><b>{{ $o['customer'] ?: __('panel.board_guest') }}</b>
            @if ($visits !== null)<span>{{ $visits === 0 ? __('panel.board_first') : __('panel.board_visits', ['count' => $visits]) }}</span>@endif
        </div>
        @if ($o['phone'])<a class="wb-plain" href="tel:{{ $o['phone'] }}" title="{{ $o['phone'] }}">{{ $icon('call') }}{{ __('panel.call') }}</a>@endif
        @if ($canChat)
            <button type="button" class="wb-plain" data-show="wb-write">{{ $icon('chat') }}{{ __('panel.chat') }}</button>
        @endif
    </div>
    @if ($canChat)
        <form class="wb-ask" id="wb-write" data-send="{{ route('vendor.message.store', ['user_id' => $order->user_id, 'user_type' => 'user']) }}" hidden>
            <label for="wb-reply">{{ __('panel.chat_write') }}</label>
            <textarea id="wb-reply" name="reply" rows="2" maxlength="1000" required></textarea>
            <div><button class="wb-go">{{ __('panel.chat_send') }}</button>@if ($chat)<a class="wb-plain" href="{{ $chat }}">{{ __('panel.chat_open') }}</a>@endif</div>
        </form>
    @endif

    @if (!$o['pickup'] && $where)<p class="wb-where">{{ $icon('store') }}<span>{{ implode(__('panel.comma'), $where) }}</span></p>@endif
    @if ($o['rider'])
        <p class="wb-where">{{ $icon('rider') }}<span>{{ $o['rider']['name'] }}</span>@if ($o['rider']['phone'])<a class="wb-plain" href="tel:{{ $o['rider']['phone'] }}">{{ $icon('call') }}{{ __('panel.call') }}</a>@endif</p>
    @endif
    @if ($o['code'])<p class="wb-where">{{ $icon('check') }}<span>{{ __('panel.board_code_about') }}</span><b class="wb-big" dir="ltr">{{ $o['code'] }}</b></p>@endif
    @if ($o['note'])<p class="wb-note">{{ $o['note'] }}</p>@endif
    @if ($order->delivery_instruction)<p class="wb-note">{{ $order->delivery_instruction }}</p>@endif
    @if ($order->unavailable_item_note)<p class="wb-note">{{ __('panel.board_if_out') }} {{ $order->unavailable_item_note }}</p>@endif
    @if ($order->cutlery)<p class="wb-note">{{ __('panel.board_cutlery') }}</p>@endif

    <ul class="wb-lines">
        @foreach ($o['lines'] as $line)
            <li>
                <b>{{ $line['quantity'] }}×</b>
                <span class="@if ($line['out']) wb-out @endif"><span>{{ $line['name'] }}</span>
                    @if ($line['options'])<small>{{ implode(' · ', $line['options']) }}</small>@endif
                    @if ($line['out'])<em>{{ __('panel.board_answer_' . $line['out'], ['name' => $line['name']]) }}</em>@endif
                </span>
                <span>{{ StoreOrderBoard::money($line['sum'] + $line['addons']) }}</span>
                @if (!$line['out'] && $canAskAboutItems)
                    <button type="button" class="wb-gone" data-item="{{ route('vendor.order.board.item', [$o['id'], $line['id']]) }}" data-sure="{{ __('panel.board_ran_out_sure') }}">{{ __('panel.board_ran_out') }}</button>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($o['prescription'] && $order->order_attachment_full_url)
        <div class="wb-photos">
            @foreach ($order->order_attachment_full_url as $photo)
                <a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.board_prescription') }}" loading="lazy"></a>
            @endforeach
        </div>
    @endif

    <dl class="wb-bill">
        @foreach ($bill as $name => $amount)
            <dt>{{ __("panel.bill_$name") }}</dt><dd>{{ StoreOrderBoard::money($amount) }}</dd>
        @endforeach
        <dt><b>{{ __('panel.bill_total') }}</b></dt><dd><b>{{ $o['total'] }}</b></dd>
        <dt>{{ __($o['cash'] ? 'panel.board_take' : 'panel.board_paid') }}</dt><dd>{{ $o['cash'] }}</dd>
    </dl>
    @if ($o['prescription'] && $canAskAboutItems)
        <button type="button" class="wb-plain" data-show="wb-amount">{{ $icon('edit') }}{{ __('panel.board_amount') }}</button>
        <form class="wb-ask" id="wb-amount" data-amount hidden>
            <label for="wb-sum">{{ __('panel.board_amount_new') }}</label>
            <input id="wb-sum" name="order_amount" type="number" inputmode="decimal" min="0" step="0.01" value="{{ round($bill['items'] ?? 0, 2) }}" required>
            <button class="wb-go">{{ __('panel.save') }}</button>
        </form>
    @endif

    <a class="wb-all" href="{{ route('vendor.order.details', $o['id']) }}">{{ __('panel.board_all') }}</a>

    @if ($o['cancel'])
        <button type="button" class="wb-all wb-danger" data-show="wb-cancel">{{ __('panel.board_cancel') }}</button>
        <form class="wb-ask" id="wb-cancel" data-step="cancel" hidden>
            <label for="wb-reason">{{ __('panel.board_reason') }}</label>
            @if (count($reasons))
                <select id="wb-reason" name="reason" required>@foreach ($reasons as $reason)<option>{{ $reason }}</option>@endforeach</select>
            @else
                <input id="wb-reason" name="reason" maxlength="255" required>
            @endif
            <button class="wb-go wb-red">{{ __('panel.board_cancel') }}</button>
        </form>
    @endif

    <footer>
        @if ($askOnDone)
            <form class="wb-ask" id="wb-done" data-step="done">
                @if ($o['cash'])<p>{{ __('panel.board_take_now', ['amount' => $o['cash']]) }}</p>@endif
                @if ($needsCode)
                    <label for="wb-otp">{{ __('panel.board_otp') }}</label>
                    <input id="wb-otp" name="otp" inputmode="numeric" autocomplete="off" maxlength="20" dir="ltr" required>
                @endif
            </form>
        @endif
        @if ($minutes)
            <div class="wb-minutes" role="group" aria-label="{{ __('panel.board_ready_in') }}">
                @foreach ($minutes['choices'] as $choice)
                    <button type="button" data-minutes="{{ $choice }}" aria-pressed="{{ $choice === $minutes['chosen'] ? 'true' : 'false' }}">{{ __('panel.board_min', ['min' => $choice]) }}</button>
                @endforeach
            </div>
        @endif
        <div class="wb-last">
            <button type="button" class="wb-plain" data-print>{{ $icon('print') }}{{ __('panel.print') }}</button>
            @if ($o['next'])
                <button class="wb-go" @if ($askOnDone) form="wb-done" @else type="button" data-step="{{ $o['next'] }}" @endif>{{ __($o['next'] === 'done' ? ($o['pickup'] ? 'panel.step_collected' : 'panel.step_delivered') : "panel.step_{$o['next']}") }}</button>
            @endif
        </div>
    </footer>
</div>
