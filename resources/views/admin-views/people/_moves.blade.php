{{-- Movements of money or points. Needs $list, $of, $by; $who shows whose they are. --}}
@php
    use App\Services\AdminPanel\WalletDesk;
    use App\Services\StoreOrderBoard;
    $sum = fn ($value) => $of === 'money' ? \App\Services\StoreOrderBoard::exact($value) : number_format((float) $value);
@endphp
<table class="wm-table pe-moves">
    <thead><tr>@if ($who ?? false)<th scope="col">{{ __('admin.find_customer') }}</th>@endif<th scope="col">{{ __('admin.move_what') }}</th><th scope="col">{{ __('admin.col_when') }}</th><th scope="col" class="wm-end">{{ __($of === 'money' ? 'admin.col_amount' : 'admin.move_points') }}</th><th scope="col" class="wm-end">{{ __('admin.move_after') }}</th></tr></thead>
    <tbody>@foreach ($list as $move)
        @php
            $about = WalletDesk::about($move);
            $in = (float) $move->credit > 0;
            $extra = (float) ($move->admin_bonus ?? 0);
            $giver = ($move->admin_id ?? null) ? $by[$move->admin_id] ?? null : null;
        @endphp
        <tr>@if ($who ?? false)<td><a class="wm-a" href="{{ route('admin.people.customer', [$move->user_id, 'wallet']) }}"><b dir="auto">{{ trim("$move->f_name $move->l_name") ?: "#$move->user_id" }}</b></a>@if ($move->phone)<small><bdi dir="ltr">{{ $move->phone }}</bdi></small>@endif</td>@endif
            <td @if ($who ?? false) data-label="{{ __('admin.move_what') }}" @endif><span><span>{{ WalletDesk::word($of, $move->transaction_type) }}</span>
                @if ($about['order'])<small>@if ($about['words']){{ $about['words'] }} · @endif @if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $about['order']) }}">{{ __('admin.move_order', ['id' => $about['order']]) }}</a>@else{{ __('admin.move_order', ['id' => $about['order']]) }}@endif</small>@elseif ($about['words'] !== '')<small dir="auto">{{ $about['words'] }}</small>@endif
                @if ($giver)<small>{{ __('admin.pay_by', ['name' => $giver]) }}</small>@endif</span></td>
            <td data-label="{{ __('admin.col_when') }}">{{ StoreOrderBoard::day($move->created_at) }}</td>
            <td class="wm-end" data-label="{{ __($of === 'money' ? 'admin.col_amount' : 'admin.move_points') }}"><span><b @class(['pe-in' => $in])><bdi dir="ltr">{{ $in ? '+' : '−' }} {{ $sum($in ? $move->credit : $move->debit) }}</bdi></b>@if ($extra > 0)<small>{{ __('admin.move_extra', ['amount' => $sum($extra)]) }}</small>@endif</span></td>
            <td class="wm-end" data-label="{{ __('admin.move_after') }}">{{ $sum($move->balance) }}</td></tr>
    @endforeach</tbody>
</table>
@include('vendor-views.money._pages', ['list' => $list])
