{{-- Everything about one order, running or long over, on a page of its own (AD-2). --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    use Illuminate\Support\Facades\Lang;
    $icon = VendorDesign::icon(...);
    $words = $state ? __("panel.state_$state") : translate($order->order_status);
    $tone = in_array($state, ['canceled', 'failed', 'refunded'], true) ? 'refused' : ($state === 'delivered' ? 'paid' : '');
    $by = $order->order_status === 'canceled' && $order->canceled_by && Lang::has("panel.order_by_$order->canceled_by") ? __("panel.order_by_$order->canceled_by") : null;
    $notes = array_filter([
        'order_note' => $o['note'], 'order_to_rider' => trim((string) $order->delivery_instruction), 'order_if_out' => trim((string) $order->unavailable_item_note),
        'order_canceled_why' => $order->order_status === 'canceled' ? (trim((string) $order->cancellation_reason) ?: __('panel.order_no_reason')) : null,
    ]);
    $way = fn (?string $method) => Lang::has("panel.paid_$method") ? __("panel.paid_$method") : \Illuminate\Support\Str::headline((string) $method);
    $payments = $order->payments->isNotEmpty() ? $order->payments : collect([(object) ['payment_method' => $order->payment_method, 'payment_status' => $order->payment_status, 'amount' => $order->order_amount]]);
    $proofs = json_decode($order->order_proof ?? '', true) ?: [];
    $config = ['panel' => route('admin.orders.panel', 'ID'), 'text' => ['undo' => __('admin.undo')]];
@endphp
@section('title', __('panel.order') . " #$order->id")
@include('admin-views.orders._files')
@section('content')
    <div class="ao ao-page" data-order="{{ $order->id }}" data-seen="{{ $order->order_status }}">
        <div class="wp-head">
            <h1>{{ __('panel.order') }} <bdi>#{{ $order->id }}</bdi></h1>
            @if ($before)<a class="wp-plain od-beside" rel="prev" href="{{ route('admin.orders.show', $before) }}" aria-label="{{ __('panel.order_before') }}" title="{{ __('panel.order_before') }}">{{ $icon('down') }}</a>@endif
            @if ($after)<a class="wp-plain od-beside od-after" rel="next" href="{{ route('admin.orders.show', $after) }}" aria-label="{{ __('panel.order_after') }}" title="{{ __('panel.order_after') }}">{{ $icon('down') }}</a>@endif
            <button type="button" class="wp-plain" data-print="{{ route('admin.orders.receipt', ['id' => $order->id, 'print' => 1]) }}">{{ $icon('print') }}{{ __('panel.print') }}</button>
            @if ($running && $may)<a class="wp-plain" href="{{ route('admin.orders.board') }}#{{ $order->id }}">{{ __('admin.on_board') }}</a>@endif
        </div>
        <p class="od-line"><span class="wm-state" data-state="{{ $tone }}">{{ $words }}</span>
            @if ($running && $card['time'])<span class="wb-time" data-tone="{{ $card['tone'] }}">{{ $card['time'] }}</span>@endif
            <span>{{ StoreOrderBoard::day($order->created_at) }}</span><span>{{ __($o['pickup'] ? 'panel.board_pickup' : 'panel.board_delivery') }}</span>
            @if ($order->scheduled)<b>{{ __('panel.board_for', ['time' => StoreOrderBoard::day($order->schedule_at)]) }}</b>@endif</p>
        <div class="od">
            <div class="od-main">
                @if ($transfer || $asked || $complaint || $cardRefund)<div class="ao-asked">@include('admin-views.orders._asked', ['page' => true])</div>@endif
                <section class="wh-card ws-card">
                    <h2>{{ __('panel.bill_items') }}</h2>
                    <ul class="od-items">
                        @foreach ($o['lines'] as $line)
                            <li><span class="od-photo">@if ($photo = $photos[$line['item']] ?? null)<img src="{{ $photo }}" alt="" loading="lazy">@else{{ $icon('products') }}@endif</span>
                                <div @class(['od-out' => $line['out']])><b dir="auto">{{ $line['name'] }}</b>@foreach ($line['options'] as $option)<small dir="auto">{{ $option }}</small>@endforeach
                                    @if ($line['out'])<em>{{ __('panel.board_answer_' . $line['out'], ['name' => $line['name']]) }}</em>@endif</div>
                                <span class="od-many">{{ $line['quantity'] }}×</span><b class="od-sum">{{ StoreOrderBoard::money($line['sum'] + $line['addons']) }}</b></li>
                        @endforeach
                    </ul>
                    @if ($o['prescription'] && $order->order_attachment_full_url)
                        <h2>{{ __('panel.board_prescription') }}</h2>
                        <div class="od-photos">@foreach ($order->order_attachment_full_url as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.board_prescription') }}" loading="lazy"></a>@endforeach</div>
                    @endif
                    <dl class="wm-sum">@foreach ($bill as $name => $amount)<div><dt>{{ __("panel.bill_$name") }}</dt><dd>{{ StoreOrderBoard::money($amount) }}</dd></div>@endforeach<div><dt>{{ __('panel.bill_total') }}</dt><dd>{{ $o['total'] }}</dd></div></dl>
                    @if ($mayEdit)<div class="od-do"><a class="wp-plain" href="{{ route('admin.order.details', ['id' => $order->id, 'edit' => 1]) }}">{{ $icon('edit') }}{{ __('admin.products_edit') }}</a></div>@endif
                </section>
                <section class="wh-card ws-card">
                    <h2>{{ __('panel.order_payment') }}</h2>
                    <dl class="wm-sum wm-small">
                        @foreach ($payments as $payment)<div><dt>{{ $way($payment->payment_method) }} <small>{{ __($payment->payment_status === 'paid' ? 'panel.board_paid' : 'panel.order_unpaid') }}</small></dt><dd>{{ StoreOrderBoard::money($payment->amount) }}</dd></div>@endforeach
                        @if ($order->transaction_reference)<div><dt>{{ __('panel.order_reference') }}</dt><dd><bdi>{{ $order->transaction_reference }}</bdi></dd></div>@endif
                    </dl>
                    @if ($o['cash'] && $running)<p class="od-cash">{{ $icon('cash') }}{{ __('panel.board_take') }} <b>{{ $o['cash'] }}</b></p>@endif
                    @if ($may && $order->payment_method !== 'cash_on_delivery')
                        <p class="ao-links"><button type="button" class="wm-a" data-show="ao-reference">{{ __($order->transaction_reference ? 'admin.reference_edit' : 'admin.reference_add') }}</button></p>
                        <form class="wb-ask" id="ao-reference" data-act="{{ route('admin.orders.reference', $order->id) }}" hidden><label>{{ __('panel.order_reference') }}<input name="reference" dir="ltr" value="{{ $order->transaction_reference }}" maxlength="30" required></label><p class="ao-wrong" role="alert" hidden></p><button class="wb-go">{{ __('panel.save') }}</button></form>
                    @endif
                </section>
            </div>
            <div class="od-side">
                <section class="wh-card ws-card ao-who">
                    @include('admin-views.orders._people')
                    @if ($o['code'])<p class="od-code"><span>{{ __('panel.board_code_about') }}</span><b dir="ltr">{{ $o['code'] }}</b></p>@endif
                    @include('admin-views.orders._steps', ['page' => true])
                </section>
                @if ($notes || $order->cutlery || $order->voice_instruction)
                    <section class="wh-card ws-card"><h2>{{ __('panel.order_notes') }}</h2>
                        <dl class="od-notes">
                            @foreach ($notes as $label => $said)<div @class(['od-bad' => $label === 'order_canceled_why'])><dt>{{ __("panel.$label") }}</dt><dd dir="auto">{{ $said }}@if ($label === 'order_canceled_why' && $by)<small>{{ $by }}</small>@endif</dd></div>@endforeach
                            @if ($order->cutlery)<div><dt>{{ __('panel.order_cutlery') }}</dt><dd>{{ __('panel.board_cutlery') }}</dd></div>@endif
                            @if ($order->voice_instruction)<div><dt>{{ __('panel.order_voice') }}</dt><dd><audio controls preload="none" src="{{ $order->voice_instruction_full_url }}"></audio></dd></div>@endif
                        </dl></section>
                @endif
                <section class="wh-card ws-card"><h2>{{ __('panel.order_steps') }}</h2>@include('admin-views.orders._history')
                    @if ($may && $running)<p class="ao-links"><button type="button" class="wm-a" data-show="ao-set">{{ __('admin.set_step') }}</button></p>@endif</section>
                @if ($proofs || $may && in_array($state, ['ready', 'way', 'delivered'], true))
                    <section class="wh-card ws-card"><h2>{{ __('panel.order_proof') }}</h2>
                        @if ($proofs)<div class="od-photos">@foreach ($order->order_proof_full_url as $at => $photo)<span><a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('panel.order_proof') }}" loading="lazy"></a>
                            @if ($may)<button type="button" class="wp-x ao-off" data-act="{{ route('admin.orders.proof.remove', $order->id) }}" data-body="{{ json_encode(['name' => is_array($proofs[$at]) ? $proofs[$at]['img'] : $proofs[$at]]) }}" data-ask="{{ __('panel.order_proof_delete_ask') }}" aria-label="{{ __('panel.delete') }}">{{ $icon('close') }}</button>@endif</span>@endforeach</div>@endif
                        @if ($may && count($proofs) < 5)<form class="od-prove" data-act="{{ route('admin.orders.proof', $order->id) }}"><label class="wp-plain">{{ $icon('camera') }}{{ __('panel.order_proof_add') }}<input type="file" name="order_proof[]" accept="image/*" multiple onchange="this.files.length && this.form.requestSubmit()"></label><p class="ao-wrong" role="alert" hidden></p><button hidden></button></form>@endif
                    </section>
                @endif
            </div>
        </div>
    </div>
@endsection
@push('scripts')<script type="application/json" id="ao-config">@json($config)</script>@endpush
