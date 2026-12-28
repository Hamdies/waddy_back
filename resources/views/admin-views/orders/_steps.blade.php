{{-- The buttons of one order, and what they ask before something that cannot be taken back. --}}
@php
    $others = [__('admin.reason_store'), __('admin.reason_out'), __('admin.reason_customer'), __('admin.reason_rider')];
    $whys = collect($reasons)->merge($others)->unique();
    $byHand = array_diff(\App\Services\AdminPanel\OrderSteps::BY_HAND, [$order->order_status]);
    $url = route('admin.orders.step', $order->id);
    $paid = $order->payment_status === 'paid' || $order->payments->where('payment_status', 'paid')->isNotEmpty();
@endphp
@if ($may && ($running || $asked || $refundable))
    <div class="ao-steps">
        @if ($running)
            <form class="wb-ask" id="ao-done" data-act="{{ $url }}" hidden>
                <input type="hidden" name="step" value="done">
                <p>{{ __($o['cash'] ? 'admin.sure_done' : 'admin.sure_done_paid', ['amount' => $o['cash']]) }}</p>
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-done">{{ __('admin.not_now') }}</button><button class="wb-go">{{ __('admin.sure_yes') }}</button></div>
            </form>
            <form class="wb-ask" id="ao-cancel" data-act="{{ $url }}" hidden>
                <input type="hidden" name="step" value="cancel">
                <label>{{ __('admin.cancel_why') }}<select name="reason" data-other required>@foreach ($whys as $why)<option>{{ $why }}</option>@endforeach<option value="">{{ __('admin.other_why') }}</option></select></label>
                <input name="other" maxlength="255" aria-label="{{ __('admin.other_why') }}" hidden disabled required>
                @if ($paid)<small>{{ __('admin.cancel_money') }}</small>@endif
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-cancel">{{ __('admin.not_now') }}</button><button class="wb-go wb-red">{{ __('admin.cancel') }}</button></div>
            </form>
            <form class="wb-ask" id="ao-set" data-act="{{ $url }}" hidden>
                <input type="hidden" name="step" value="set">
                <label>{{ __('admin.set_step') }}<select name="to">@foreach ($byHand as $step)<option value="{{ $step }}">{{ __("admin.did_$step") }}</option>@endforeach</select></label>
                <small>{{ __('admin.set_step_about') }}</small>
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-set">{{ __('admin.not_now') }}</button><button class="wb-go">{{ __('admin.set') }}</button></div>
            </form>
        @endif
        @if ($asked)
            <form class="wb-ask" id="ao-yes" data-act="{{ route('admin.orders.decide', $order->id) }}" hidden>
                <input type="hidden" name="yes" value="1">
                <label>{{ __('admin.complaint_note') }}<input name="note" maxlength="1000"></label>
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-yes">{{ __('admin.not_now') }}</button><button class="wb-go">{{ __('admin.refund_button', ['amount' => \App\Services\StoreOrderBoard::money($complaint['amount'] ?? $order->order_amount - $order->delivery_charge - $order->dm_tips)]) }}</button></div>
            </form>
            <form class="wb-ask" id="ao-no" data-act="{{ route('admin.orders.decide', $order->id) }}" hidden>
                <input type="hidden" name="yes" value="0">
                <label>{{ __('admin.refuse_why') }}<input name="note" maxlength="1000" required></label>
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-no">{{ __('admin.not_now') }}</button><button class="wb-go wb-red">{{ __('admin.refuse') }}</button></div>
            </form>
        @endif
        @if ($refundable)
            <form class="wb-ask ao-refund" id="ao-refund" data-act="{{ route('admin.orders.refund', $order->id) }}" data-all="{{ $refundable['all'] }}" data-delivery="{{ $refundable['delivery'] }}" data-say="{{ __('admin.refund_button', ['amount' => ':amount']) }}" data-money="{{ \App\Services\StoreOrderBoard::money(1) }}" hidden>
                <fieldset class="ao-choice"><legend>{{ __('admin.refund_what') }}</legend>
                    @if ($refundable['all'] > 0)<label><input type="radio" name="what" value="all" checked><span>{{ __('admin.refund_all') }}</span></label>@endif
                    @if ($refundable['lines'])<label><input type="radio" name="what" value="items"><span>{{ __('admin.refund_items') }}</span></label>@endif
                    @if ($refundable['delivery'] > 0)<label><input type="radio" name="what" value="delivery"><span>{{ __('admin.refund_delivery') }}</span></label>@endif
                </fieldset>
                <ul class="ao-lines" hidden>
                    @foreach ($refundable['lines'] as $line)
                        @php $name = collect($o['lines'])->firstWhere('id', $line['id'])['name'] ?? ''; @endphp
                        <li><span dir="auto">{{ $name }}<small>{{ \App\Services\StoreOrderBoard::money($line['each']) }}</small></span>
                            <select data-line="{{ $line['id'] }}" data-each="{{ $line['each'] }}" aria-label="{{ $name }}">@foreach (range(0, $line['quantity']) as $many)<option>{{ $many }}</option>@endforeach</select></li>
                    @endforeach
                </ul>
                @if ($refundable['card'] || $refundable['wallet'])
                    <fieldset class="ao-choice"><legend>{{ __('admin.refund_to') }}</legend>
                        @if ($refundable['card'])<label><input type="radio" name="to" value="card" checked><span>{{ __('admin.to_card') }}</span></label>@endif
                        @if ($refundable['wallet'])<label><input type="radio" name="to" value="wallet" @checked(!$refundable['card'])><span>{{ __('admin.to_wallet') }}</span></label>@endif
                    </fieldset>
                @else
                    <input type="hidden" name="to" value="wallet"><small class="ao-warm">{{ __('admin.to_hand') }}</small>
                @endif
                <label>{{ __('admin.refund_why') }}<select name="reason" data-other>@foreach (['missing', 'wrong', 'bad', 'late'] as $why)<option>{{ __("admin.why_$why") }}</option>@endforeach<option value="">{{ __('admin.other_why') }}</option></select></label>
                <input name="other" maxlength="255" aria-label="{{ __('admin.other_why') }}" hidden disabled required>
                <small data-pays="store">{{ __('admin.refund_store_pays') }}</small><small data-pays="waddy" hidden>{{ __('admin.refund_waddy_pays') }}</small>
                <p class="ao-wrong" role="alert" hidden></p>
                <div><button type="button" class="wb-plain" data-show="ao-refund">{{ __('admin.not_now') }}</button><button class="wb-go wb-red" data-sum></button></div>
            </form>
        @endif
        <div class="ao-last">
            @if ($next === 'give')
                <button type="button" class="wb-go" data-show="ao-riders">{{ __('admin.give_rider') }}</button>
            @elseif ($next === 'done')
                <button type="button" class="wb-go" data-show="ao-done">{{ __($o['pickup'] ? 'admin.step_collected' : 'admin.step_done') }}</button>
            @elseif ($next)
                <button type="button" class="wb-go" data-act="{{ $url }}" data-body="{{ json_encode(['step' => $next]) }}">{{ __("admin.step_$next") }}</button>
            @endif
            @if ($asked && !($page ?? false))
                <button type="button" class="wb-go" data-show="ao-yes">{{ __('admin.refund') }}</button><button type="button" class="ao-quiet ao-red" data-show="ao-no">{{ __('admin.refuse') }}</button>
            @elseif ($refundable)
                <button type="button" class="wb-go" data-show="ao-refund">{{ __('admin.refund') }}</button>
            @endif
            @if ($running)
                <button type="button" class="ao-quiet ao-red" data-show="ao-cancel">{{ __('admin.cancel') }}</button>
            @endif
        </div>
    </div>
@endif
