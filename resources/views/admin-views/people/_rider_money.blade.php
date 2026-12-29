@php
    use App\Http\Controllers\Admin\MoneyController;
    use App\Services\AdminPanel\RiderDesk;
    use App\Services\StoreOrderBoard;
    $out = $held['free'] < 0;
    $way = fn (?string $said) => $said && $said !== 'cash in' && !str_contains($said, '_') ? $said : null;
@endphp
<div class="as-two pe-first">
    <div class="as-side">
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.rd_moves') }}">@foreach ([null, ...RiderDesk::MOVES] as $each)<a href="{{ route('admin.people.rider', array_filter(['rider' => $rider->id, 'tab' => 'money', 'kind' => $each])) }}" @if ($each === $kind) aria-current="page" @endif>{{ __($each ? "admin.rmove_$each" : 'admin.cust_all') }}</a>@endforeach</nav>
        <section class="wh-card wm-list"><h2>{{ __('admin.rd_moves') }}</h2>
            @if ($moves->isEmpty())
                <p class="wm-none">{{ __('admin.rd_moves_none') }}</p>
            @else
                <table class="wm-table pe-moves">
                    <thead><tr><th scope="col">{{ __('admin.move_what') }}</th><th scope="col">{{ __('admin.col_when') }}</th><th scope="col" class="wm-end">{{ __('admin.col_amount') }}</th></tr></thead>
                    <tbody>@foreach ($moves as $move)
                        @php $order = in_array($move->kind, ['earned', 'cash'], true) && ctype_digit((string) $move->about) ? $move->about : null; @endphp
                        <tr><td><span><span>{{ __("admin.rmove_$move->kind") }}</span>@if ($order)<small>@if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $order) }}">{{ __('admin.move_order', ['id' => $order]) }}</a>@else{{ __('admin.move_order', ['id' => $order]) }}@endif</small>@elseif ($move->about && !$order)<small dir="auto">{{ implode(' · ', array_filter([$way($move->way), $move->about])) }}</small>@elseif ($way($move->way))<small dir="auto">{{ $way($move->way) }}</small>@endif</span></td>
                            <td data-label="{{ __('admin.col_when') }}">{{ $move->at ? StoreOrderBoard::day($move->at) : '–' }}</td>
                            <td class="wm-end" data-label="{{ __('admin.col_amount') }}"><span><b @class(['pe-in' => $move->kind === 'earned'])>{{ $cash($move->amount) }}</b>@if ($move->extra > 0)<small>{{ __('admin.rd_tip_in', ['amount' => $cash($move->extra)]) }}</small>@endif</span></td></tr>
                    @endforeach</tbody>
                </table>
                @include('vendor-views.money._pages', ['list' => $moves])
            @endif
        </section>
    </div>
    <div class="as-side">
        <section class="wh-card wh-today pe-has"><h2>{{ __($out ? 'admin.rd_owes_waddy' : 'admin.rd_gets') }}</h2><strong>{{ $cash(abs($held['free'])) }}</strong><small>{{ __($rider->earning ? 'admin.pay_order_about' : 'admin.pay_salary_about') }}</small></section>
        <section class="wh-card"><h2>{{ __('admin.rd_how') }}</h2>
            <dl class="mo-parts">@foreach (['earned' => 1, 'got' => -1, 'waits' => -1, 'cash' => -1] as $part => $sign)
                @continue($part === 'waits' && !$held['waits'])
                <div><dt>{{ __("admin.rheld_$part") }}</dt><dd><bdi dir="ltr">{{ $sign > 0 || !$held[$part] ? '' : '− ' }}{{ $cash($held[$part]) }}</bdi></dd></div>@endforeach</dl>
        </section>
    </div>
</div>
