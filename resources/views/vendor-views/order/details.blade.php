{{-- Everything about one order, running or long over (RD-7). Running orders are moved on at the board. --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $place = $o['address'];
    $where = array_filter([$place['address'] ?? null, $place['road'] ?? null ? __('panel.road', ['at' => $place['road']]) : null, $place['house'] ?? null ? __('panel.house', ['at' => $place['house']]) : null, $place['floor'] ?? null ? __('panel.floor', ['at' => $place['floor']]) : null]);
    $notes = array_filter([
        'order_note' => $o['note'], 'order_to_rider' => trim((string) $order->delivery_instruction),
        'order_if_out' => trim((string) $order->unavailable_item_note),
        'order_canceled_why' => $order->order_status === 'canceled' ? (trim((string) $order->cancellation_reason) ?: __('panel.order_no_reason')) : null,
    ]);
    $by = $order->order_status === 'canceled' && $order->canceled_by && \Illuminate\Support\Facades\Lang::has("panel.order_by_$order->canceled_by") ? __("panel.order_by_$order->canceled_by") : null;
    $way = fn (?string $method) => \Illuminate\Support\Facades\Lang::has("panel.paid_$method") ? __("panel.paid_$method") : \Illuminate\Support\Str::headline((string) $method);
    $payments = $order->payments->isNotEmpty() ? $order->payments : collect([(object) ['payment_method' => $order->payment_method, 'payment_status' => $order->payment_status, 'amount' => $order->order_amount]]);
    $proofs = json_decode($order->order_proof ?? '', true) ?: [];
    $bad = in_array($state, ['canceled', 'failed', 'refunded'], true);
    $editable = $o['prescription'] && $canAskAboutItems;
@endphp

@section('title', __('panel.order') . " #$order->id")

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('order.css') }}">
@endpush

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.order') }} <bdi>#{{ $order->id }}</bdi></h1>
        @if ($before)<a class="wp-plain od-beside" rel="prev" href="{{ route('vendor.order.details', $before) }}" aria-label="{{ __('panel.order_before') }}" title="{{ __('panel.order_before') }}">{{ $icon('down') }}</a>@endif
        @if ($after)<a class="wp-plain od-beside od-after" rel="next" href="{{ route('vendor.order.details', $after) }}" aria-label="{{ __('panel.order_after') }}" title="{{ __('panel.order_after') }}">{{ $icon('down') }}</a>@endif
        <a class="wp-plain" target="_blank" rel="noopener" href="{{ route('vendor.order.board.receipt', ['id' => $order->id, 'print' => 1]) }}">{{ $icon('print') }}{{ __('panel.print') }}</a>
        @if ($o['column'])<a class="wp-go" href="{{ route('vendor.order.board') }}#{{ $order->id }}">{{ __('panel.order_on_board') }}</a>@endif
    </div>
    <p class="od-line">
        <span class="wm-state" data-state="{{ $bad ? 'refused' : ($state === 'delivered' ? 'paid' : '') }}">{{ $state ? __("panel.state_$state") : translate($order->order_status) }}</span>
        <span>{{ StoreOrderBoard::day($order->created_at) }}</span>
        <span>{{ __($o['pickup'] ? 'panel.board_pickup' : 'panel.board_delivery') }}</span>
        @if ($order->scheduled)<b>{{ __('panel.board_for', ['time' => StoreOrderBoard::day($order->schedule_at)]) }}</b>@endif
    </p>

    <div class="od">
        <div class="od-main">
            <section class="wh-card ws-card">
                <h2>{{ __('panel.bill_items') }}</h2>
                <ul class="od-items">
                    @foreach ($o['lines'] as $line)
                        <li>
                            <span class="od-photo">@if ($photo = $photos[$line['item']] ?? null)<img src="{{ $photo }}" alt="" loading="lazy">@else{{ $icon('products') }}@endif</span>
                            <div @class(['od-out' => $line['out']])>
                                <b dir="auto">@if ($canItems && $line['item'] && isset($photos[$line['item']]))<a href="{{ route('vendor.item.view', $line['item']) }}">{{ $line['name'] }}</a>@else{{ $line['name'] }}@endif</b>
                                @foreach ($line['options'] as $option)<small dir="auto">{{ $option }}</small>@endforeach
                                @if ($line['out'])<em>{{ __('panel.board_answer_' . $line['out'], ['name' => $line['name']]) }}</em>@endif
                            </div>
                            <span class="od-many">{{ $line['quantity'] }}×</span>
                            <b class="od-sum">{{ StoreOrderBoard::money($line['sum'] + $line['addons']) }}</b>
                        </li>
                    @endforeach
                </ul>
                @if ($o['prescription'] && $order->order_attachment_full_url)
                    <h2>{{ __('panel.board_prescription') }}</h2>
                    <div class="od-photos">@foreach ($order->order_attachment_full_url as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.board_prescription') }}" loading="lazy"></a>@endforeach</div>
                @endif
                <dl class="wm-sum">
                    @foreach ($bill as $name => $amount)<div><dt>{{ __("panel.bill_$name") }}</dt><dd>{{ StoreOrderBoard::money($amount) }}</dd></div>@endforeach
                    <div><dt>{{ __('panel.bill_total') }}</dt><dd>{{ $o['total'] }}</dd></div>
                </dl>
                @if ($editable)
                    <div class="od-do">
                        <button type="button" class="wp-plain" data-open="od-amount">{{ $icon('edit') }}{{ __('panel.board_amount') }}</button>
                        <button type="button" class="wp-plain" data-open="od-discount">{{ $icon('edit') }}{{ __('panel.order_discount') }}</button>
                    </div>
                @endif
            </section>

            <section class="wh-card ws-card">
                <h2>{{ __('panel.order_payment') }}</h2>
                <dl class="wm-sum wm-small">
                    @foreach ($payments as $payment)
                        <div><dt>{{ $way($payment->payment_method) }} <small>{{ __($payment->payment_status === 'paid' ? 'panel.board_paid' : 'panel.order_unpaid') }}</small></dt><dd>{{ StoreOrderBoard::money($payment->amount) }}</dd></div>
                    @endforeach
                    @if ($order->transaction_reference)<div><dt>{{ __('panel.order_reference') }}</dt><dd><bdi>{{ $order->transaction_reference }}</bdi></dd></div>@endif
                </dl>
                @if ($o['cash'] && $o['column'])<p class="od-cash">{{ $icon('cash') }}{{ __('panel.board_take') }} <b>{{ $o['cash'] }}</b></p>@endif
            </section>
        </div>

        <div class="od-side">
            <section class="wh-card ws-card">
                <h2>{{ __('panel.customer') }}</h2>
                <div class="od-who"><div><b dir="auto">{{ $o['customer'] ?: __('panel.board_guest') }}</b>@if ($visits !== null)<small>{{ $visits === 0 ? __('panel.board_first') : __('panel.order_visits', ['count' => $visits]) }}</small>@endif</div>
                    @if ($o['phone'])<a class="wp-plain" href="tel:{{ $o['phone'] }}">{{ $icon('call') }}<bdi>{{ $o['phone'] }}</bdi></a>@endif</div>
                @if (!$o['pickup'] && $where)<p class="od-where"><span>{{ implode(__('panel.comma'), $where) }}</span>@if ($map)<a class="wm-a" href="{{ $map }}" target="_blank" rel="noopener">{{ __('panel.order_map') }}</a>@endif</p>@endif
            </section>

            @if ($o['rider'] || $o['needs_rider'] || $o['code'])
                <section class="wh-card ws-card">
                    <h2>{{ __('panel.order_rider') }}</h2>
                    @if ($o['rider'])
                        <div class="od-who"><div><b dir="auto">{{ $o['rider']['name'] }}</b>@if ($riderMap)<small><a class="wm-a" href="{{ $riderMap }}" target="_blank" rel="noopener">{{ __('panel.order_rider_at') }}</a></small>@endif</div>
                            @if ($o['rider']['phone'])<a class="wp-plain" href="tel:{{ $o['rider']['phone'] }}">{{ $icon('call') }}<bdi>{{ $o['rider']['phone'] }}</bdi></a>@endif</div>
                    @elseif ($o['needs_rider'])<p class="wg-small">{{ __('panel.order_rider_none') }}</p>@endif
                    @if ($o['code'])<p class="od-code"><span>{{ __('panel.board_code_about') }}</span><b dir="ltr">{{ $o['code'] }}</b></p>@endif
                </section>
            @endif

            @if ($notes || $order->cutlery || $order->voice_instruction)
                <section class="wh-card ws-card">
                    <h2>{{ __('panel.order_notes') }}</h2>
                    <dl class="od-notes">
                        @foreach ($notes as $label => $words)<div @class(['od-bad' => $label === 'order_canceled_why'])><dt>{{ __("panel.$label") }}</dt><dd dir="auto">{{ $words }}@if ($label === 'order_canceled_why' && $by)<small>{{ $by }}</small>@endif</dd></div>@endforeach
                        @if ($order->cutlery)<div><dt>{{ __('panel.order_cutlery') }}</dt><dd>{{ __('panel.board_cutlery') }}</dd></div>@endif
                        @if ($order->voice_instruction)<div><dt>{{ __('panel.order_voice') }}</dt><dd><audio controls preload="none" src="{{ $order->voice_instruction_full_url }}"></audio></dd></div>@endif
                    </dl>
                </section>
            @endif

            <section class="wh-card ws-card">
                <h2>{{ __('panel.order_steps') }}</h2>
                <ol class="od-steps">@foreach ($steps as $step => $at)<li><span>{{ __("panel.order_step_$step") }}</span><time>{{ StoreOrderBoard::day($at) }}</time></li>@endforeach</ol>
            </section>

            @if ($proofs || $mayProve && in_array($state, ['ready', 'way', 'delivered'], true))
                <section class="wh-card ws-card">
                    <h2>{{ __('panel.order_proof') }}</h2>
                    @if ($proofs)
                        <div class="od-photos">
                            @foreach ($order->order_proof_full_url as $at => $photo)
                                <span><a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.order_proof') }}" loading="lazy"></a>
                                    @if ($mayProve && count($proofs) > 1)<form action="{{ route('vendor.order.remove-proof-image') }}" data-send data-ask="{{ __('panel.order_proof_delete_ask') }}">@csrf<input type="hidden" name="id" value="{{ $order->id }}"><input type="hidden" name="name" value="{{ is_array($proofs[$at]) ? $proofs[$at]['img'] : $proofs[$at] }}"><button class="wp-x" aria-label="{{ __('panel.delete') }}">{{ $icon('close') }}</button></form>@endif</span>
                            @endforeach
                        </div>
                    @endif
                    @if ($mayProve && count($proofs) < 5)
                        <form class="od-prove" action="{{ route('vendor.order.add-order-proof', $order->id) }}" data-send>
                            @csrf
                            <label class="wp-plain">{{ $icon('camera') }}{{ __('panel.order_proof_add') }}<input type="file" name="order_proof[]" accept="image/*" multiple onchange="this.files.length && this.form.requestSubmit()"></label>
                            <p class="wp-wrong" role="alert" hidden></p><button hidden></button>
                        </form>
                    @endif
                </section>
            @endif
        </div>
    </div>

    @if ($editable)
        @foreach (['amount' => ['update-order-amount', 'order_amount', 'board_amount', 'board_amount_new', $bill['items'] ?? 0], 'discount' => ['update-discount-amount', 'discount_amount', 'order_discount', 'order_discount_new', $order->store_discount_amount]] as $what => [$route, $field, $title, $label, $value])
            <dialog class="wd-dialog wp-dialog wg-dialog" id="od-{{ $what }}" aria-labelledby="od-{{ $what }}-title">
                <form action="{{ route("vendor.order.$route") }}" data-send novalidate>
                    @csrf
                    <input type="hidden" name="order_id" value="{{ $order->id }}">
                    <header><h2 id="od-{{ $what }}-title">{{ __("panel.$title") }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                    <label class="wm-field"><span>{{ __("panel.$label") }} ({{ \App\CentralLogics\Helpers::currency_symbol() }})</span><input name="{{ $field }}" inputmode="decimal" value="{{ round($value, 2) }}"></label>
                    <p class="wp-wrong" role="alert" hidden></p>
                    <button class="wp-go">{{ __('panel.save') }}</button>
                </form>
            </dialog>
        @endforeach
    @endif
@endsection
