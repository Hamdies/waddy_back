{{-- What waits for a word from Waddy: a bank transfer, a complaint, a card refund the bank did not take. --}}
@if ($transfer)
    <section class="ao-box" data-tone="{{ ['pending' => 'warm', 'denied' => 'bad'][$transfer['status']] ?? '' }}">
        <h3>{{ __('admin.transfer') }}@if ($transfer['method']) · {{ $transfer['method'] }}@endif</h3>
        <p><b>{{ __('admin.transfer_' . (in_array($transfer['status'], ['pending', 'denied', 'verified'], true) ? $transfer['status'] : 'pending')) }}</b> {{ $o['total'] }}</p>
        <dl>@foreach ($transfer['fields'] as $label => $words)<div><dt>{{ \Illuminate\Support\Str::headline($label) }}</dt><dd dir="auto">{{ $words }}</dd></div>@endforeach</dl>
        @if ($transfer['customer_note'])<p dir="auto">{{ $transfer['customer_note'] }}</p>@endif
        @if ($transfer['note'])<p><b>{{ __('admin.complaint_answer') }}</b> <span dir="auto">{{ $transfer['note'] }}</span></p>@endif
        @if ($may && $order->order_status === 'pending' && in_array($transfer['status'], ['pending', 'denied'], true))
            <div class="ao-row">
                <button type="button" class="wb-go" data-act="{{ route('admin.orders.transfer', $order->id) }}" data-body='{"verdict":"yes"}'>{{ __('admin.transfer_yes') }}</button>
                <button type="button" class="wb-plain" data-act="{{ route('admin.orders.transfer', $order->id) }}" data-body='{"verdict":"cash"}'>{{ __('admin.transfer_cash') }}</button>
                @if ($transfer['status'] === 'pending')<button type="button" class="wb-plain ao-red" data-show="ao-not-found">{{ __('admin.transfer_no') }}</button>@endif
            </div>
            <form class="wb-ask" id="ao-not-found" data-act="{{ route('admin.orders.transfer', $order->id) }}" hidden>
                <input type="hidden" name="verdict" value="no">
                <label>{{ __('admin.transfer_no_why') }}<input name="note" maxlength="255" required></label>
                <p class="ao-wrong" role="alert" hidden></p>
                <button class="wb-go wb-red">{{ __('admin.transfer_no') }}</button>
            </form>
        @endif
    </section>
@endif
@if ($asked || $complaint)
    <section class="ao-box" data-tone="{{ $asked ? 'warm' : '' }}">
        <h3>{{ __($asked || $complaint['note'] ? 'admin.complaint' : 'admin.refund') }}</h3>
        @if ($complaint)
            <p><b>{{ __($asked ? 'admin.complaint_asks' : ($complaint['status'] === 'approved' ? 'admin.complaint_given' : 'admin.complaint_refused'), ['amount' => \App\Services\StoreOrderBoard::money($complaint['amount'])]) }}</b>
                @if (in_array($complaint['method'], ['card', 'wallet', 'manual'], true)) · {{ __('admin.how_' . $complaint['method']) }}@endif</p>
            @if ($complaint['reason'])<p dir="auto">{{ $complaint['reason'] }}</p>@endif
            @if ($complaint['note'])<p dir="auto">{{ $complaint['note'] }}</p>@endif
            @if ($complaint['items'])<dl>@foreach ($complaint['items'] as $item)<div><dt dir="auto">{{ $item['quantity'] ?? 1 }}× {{ $item['name'] ?? '' }}</dt><dd>{{ \App\Services\StoreOrderBoard::money($item['amount'] ?? 0) }}</dd></div>@endforeach</dl>@endif
            @if ($complaint['images'])<div class="od-photos">@foreach ($complaint['images'] as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('admin.complaint') }}" loading="lazy"></a>@endforeach</div>@endif
            {{-- Shown rounded: the two parts must still make the whole --}}
            @php $storePays = round($complaint['pays']['store'] ?? 0, (int) (config('round_up_to_digit') ?? 2)); @endphp
            @if ($complaint['pays'] && $complaint['pays']['waddy'] !== null)<p>{{ __('admin.complaint_pays', ['store' => \App\Services\StoreOrderBoard::money($storePays), 'waddy' => \App\Services\StoreOrderBoard::money($complaint['amount'] - $storePays)]) }}</p>@endif
            @if ($complaint['admin_note'] && !$asked)<p><b>{{ __('admin.complaint_answer') }}</b> <span dir="auto">{{ $complaint['admin_note'] }}</span></p>@endif
        @else
            <p>{{ __('admin.complaint_none') }}</p>
        @endif
        @if ($asked && $may && ($page ?? false))
            <div class="ao-row"><button type="button" class="wb-go" data-show="ao-yes">{{ __('admin.refund') }}</button><button type="button" class="wb-plain ao-red" data-show="ao-no">{{ __('admin.refuse') }}</button></div>
        @endif
    </section>
@endif
@if ($cardRefund)
    <section class="ao-box" data-tone="{{ $cardRefund->status === 'failed' ? 'bad' : '' }}">
        <h3>{{ __('admin.card_refund') }}</h3>
        <p><b>{{ \App\Services\StoreOrderBoard::money($cardRefund->amount) }}</b> · {{ __('admin.card_' . (['requested' => 'pending', 'succeeded' => 'completed'][$cardRefund->status] ?? $cardRefund->status)) }}</p>
        @if ($may && $cardRefund->status === 'failed')
            <div class="ao-row">
                <button type="button" class="wb-go" data-act="{{ route('admin.orders.card', $cardRefund->id) }}" data-body='{"how":"again"}'>{{ __('admin.card_again') }}</button>
                @if (!$order->is_guest)<button type="button" class="wb-plain" data-act="{{ route('admin.orders.card', $cardRefund->id) }}" data-body='{"how":"wallet"}'>{{ __('admin.card_wallet') }}</button>@endif
            </div>
        @endif
    </section>
@endif
