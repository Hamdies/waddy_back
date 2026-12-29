{{-- One voucher as a line: who won it, its code, and how it stands. Needs $prize; $place shows where it is for. --}}
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    $state = SpotsDesk::voucher($prize);
    $said = match ($state) {
        'used' => $prize->redeemed_at ? __('admin.sp_voucher_used_on', ['date' => OfferWords::day($prize->redeemed_at->toDateString())]) : __('admin.sp_voucher_used'),
        'over' => __('admin.sp_voucher_over'),
        default => $prize->expires_at ? __('panel.coupon_until', ['date' => OfferWords::day($prize->expires_at->toDateString())]) : __('admin.sp_voucher_open'),
    };
@endphp
<tr>
    <td>@include('admin-views.grow._spot_who', ['user' => $prize->user])</td>
    <td data-label="{{ __('admin.sp_code') }}"><span class="wg-code" dir="ltr">{{ $prize->code }}</span></td>
    <td data-label="{{ __('admin.sp_for') }}"><span><bdi>{{ SpotsDesk::name($prize->place) }}</bdi>@if ($prize->value_cap)<small>{{ __('admin.sp_up_to', ['amount' => StoreOrderBoard::money((float) $prize->value_cap)]) }}</small>@endif</span></td>
    <td data-label="{{ __('admin.sp_state') }}"><span class="wm-state" data-state="{{ ['used' => 'paid', 'over' => 'quiet', 'open' => 'waiting'][$state] }}">{{ $said }}</span></td>
    <td>@if ($state === 'open')<div class="wg-acts"><form action="{{ route('admin.grow.spots.voucher.used', $prize->id) }}" data-send data-ask="{{ __('admin.sp_voucher_ask', ['code' => $prize->code]) }}">@csrf<button class="wp-link">{{ __('admin.sp_voucher_mark') }}</button></form></div>@endif</td>
</tr>
