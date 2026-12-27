{{-- What the store will receive, when, and what it already received (RD-4). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreMoney;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $cash = fn ($amount) => StoreOrderBoard::money($amount);
    $main = $accounts->firstWhere('is_default', true) ?? $accounts->first();
    $called = fn ($account) => trim($account->method_name . ' ' . StoreMoney::ending($account->method_fields));
    $automatic = $money['automatic'];
    $add = route('vendor.wallet-method.index', ['add' => 1, 'back' => 'balance']);
    // To the piastre: shown amounts may be rounded up, and that much could not be withdrawn.
    $exact = number_format($money['available'], fmod($money['available'], 1) ? 2 : 0);
@endphp

@section('title', __('panel.wallet'))

@include('vendor-views.money._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.wallet') }}</h1>

    @if ($paid)
        <p class="wp-note {{ $paid === 'pay_done' ? 'wp-calm' : '' }}">{{ __("panel.$paid") }}</p>
    @endif

    @if ($money['refused'])
        <section class="wh-card wm-need" data-tone="bad">
            <span class="wh-round" data-tone="bad">{{ $icon('warn') }}</span>
            <p><b>{{ __('panel.refused_title', ['amount' => $cash($money['refused']->amount)]) }}</b>
                <span>{{ $money['refused']->transaction_note ? __('panel.refused_note', ['note' => rtrim($money['refused']->transaction_note, '. ')]) : __('panel.refused_about') }}</span></p>
            @if ($canAccounts)<a class="wh-do" href="{{ route('vendor.wallet-method.index') }}">{{ __('panel.refused_do') }}</a>@endif
        </section>
    @endif

    @if ($money['held'] > 0)
        <section class="wh-card wm-need">
            <span class="wh-round" data-tone="warm">{{ $icon('cash') }}</span>
            <p><b>{{ __('panel.held_title', ['amount' => $cash($money['held'])]) }}</b><span>{{ __($money['settle'] > 0 ? ($gateways ? 'panel.held_or_pay' : 'panel.held_about') : ($gateways ? 'panel.held_pay' : 'panel.held_later')) }}</span></p>
            @if ($money['settle'] > 0)
                <form action="{{ route('vendor.wallet.make_wallet_adjustment') }}" data-send>@csrf<button class="wh-do wm-go">{{ __('panel.settle_do', ['amount' => $cash($money['settle'])]) }}</button></form>
            @endif
            @if ($money['pay'] && $gateways)
                <button type="button" class="wh-do" data-open="wm-pay">{{ __('panel.pay_do') }}</button>
            @endif
        </section>
    @endif

    <div class="wm-two wh-first">
        <section class="wh-card wh-today wm-hero">
            <h2>{{ __('panel.available') }}</h2>
            <strong>{{ $cash($money['available']) }}</strong>
            @if ($money['waiting'] > 0)
                <p>{{ __($automatic ? 'panel.waiting_payout' : 'panel.waiting_about', ['amount' => $cash($money['waiting'])]) }}</p>
            @endif
            @if ($automatic)
                <div class="wm-when">{{ $icon('clock') }}<span>{{ __('panel.auto_' . $automatic['every'], ['day' => $automatic['every'] === 'weekly' ? __('panel.day_' . $automatic['day']) : '']) }}
                    {{ $automatic['from'] > 0 ? __('panel.auto_from', ['amount' => $cash($automatic['from'])]) : '' }} {{ $automatic['days'] ? __('panel.auto_days', ['days' => $automatic['days']]) : '' }}</span></div>
            @elseif ($money['available'] <= 0)
                <p class="wm-dim">{{ __($money['held'] > 0 ? 'panel.withdraw_cash_first' : 'panel.withdraw_none') }}</p>
            @elseif ($usable->isEmpty())
                <p class="wm-dim">{{ __($canAccounts ? 'panel.withdraw_needs_account' : 'panel.withdraw_ask_owner') }}</p>
                @if ($canAccounts)<a class="wp-go" href="{{ $add }}">{{ $icon('plus') }}{{ __('panel.account_add') }}</a>@endif
            @else
                <button type="button" class="wp-go" data-open="wm-withdraw">{{ __('panel.withdraw') }}</button>
                <small>{{ __('panel.withdraw_about') }}</small>
            @endif
        </section>

        <section class="wh-card">
            <h2>{{ __('panel.adds_up') }}</h2>
            <dl class="wm-sum">
                <div><dt>{{ __('panel.sum_earned') }}<small>{{ __('panel.sum_earned_about') }}</small></dt><dd>{{ $cash($money['earned']) }}</dd></div>
                <div><dt>{{ __('panel.sum_received') }}</dt><dd>{{ $cash(-$money['withdrawn']) }}</dd></div>
                @if ($money['waiting'] > 0)<div><dt>{{ __($automatic ? 'panel.sum_waiting' : 'panel.money_waiting') }}</dt><dd>{{ $cash(-$money['waiting']) }}</dd></div>@endif
                @if ($money['held'] > 0)<div><dt>{{ __('panel.sum_held') }}</dt><dd>{{ $cash(-$money['held']) }}</dd></div>@endif
                <div><dt>{{ __($money['balance'] < 0 ? 'panel.sum_owed' : 'panel.available') }}</dt><dd>{{ $cash(abs($money['balance'])) }}</dd></div>
            </dl>
        </section>

        <section class="wh-card wm-account">
            <h2>{{ __('panel.goes_to') }}</h2>
            @if ($main)
                <p><b>{{ $called($main) }}</b>
                    @if (!$main->is_default && $automatic)<span class="wp-bad">{{ __('panel.account_no_main') }}</span>@endif</p>
                @if ($canAccounts)<a class="wp-plain" href="{{ route('vendor.wallet-method.index') }}">{{ __('panel.account_change') }}</a>@endif
            @else
                <p>{{ __($automatic ? 'panel.account_none_auto' : 'panel.account_none') }}</p>
                @if ($canAccounts)<a class="wp-plain" href="{{ $add }}">{{ __('panel.account_add') }}</a>@endif
            @endif
        </section>
    </div>

    <section class="wh-card wm-list" id="history">
        <div class="wm-over">
            <h2>{{ __('panel.money_history') }}</h2>
            <nav class="wm-chips" aria-label="{{ __('panel.money_history') }}">
                @foreach (['' => 'all', 'withdrawal' => 'withdrawals', 'payout' => 'payouts', 'cash' => 'cash'] as $key => $name)
                    <a href="{{ route('vendor.wallet.index', array_filter(['show' => $key])) }}#history" @if ((string) $kind === $key) aria-current="true" @endif>{{ __("panel.show_$name") }}</a>
                @endforeach
            </nav>
        </div>
        @if ($history->isEmpty())
            <p class="wm-none">{{ __('panel.money_history_none') }}</p>
        @else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.what') }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col" class="wm-end">{{ __('panel.amount') }}</th><th scope="col">{{ __('panel.history_state') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($history as $row)
                        @php($state = $row->kind === 'withdrawal' || $row->kind === 'payout' ? ['waiting', 'paid', 'refused'][$row->state] ?? 'waiting' : 'paid')
                        <tr>
                            <td><b>{{ __("panel.did_$row->kind") }}</b><small>@if ($row->account){{ $row->account }} · @endif<bdi>#{{ $row->number }}</bdi></small>
                                @if ($row->note && $state === 'refused')<small class="wp-bad">{{ $row->note }}</small>@endif</td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($row->created_at) }}
                                @if ($state === 'paid' && $row->updated_at && $row->updated_at > $row->created_at && in_array($row->kind, ['withdrawal', 'payout'], true))<small>{{ __('panel.paid_on', ['day' => StoreOrderBoard::day($row->updated_at)]) }}</small>@endif</td>
                            <td class="wm-end" data-label="{{ __('panel.amount') }}"><b>{{ $cash($row->amount) }}</b></td>
                            <td data-label="{{ __('panel.history_state') }}"><span class="wm-state" data-state="{{ $state }}">{{ __("panel.money_$state") }}</span></td>
                            <td class="wm-end">@if ($row->kind === 'withdrawal' && $state === 'waiting')
                                <form action="{{ route('vendor.wallet.close-request', $row->id) }}" data-send>@csrf @method('DELETE')<button class="wp-link">{{ __('panel.withdraw_take_back') }}</button></form>
                            @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $history->fragment('history')])
        @endif
    </section>

    @if ($year)
        @php($top = max(1, ...array_column($year, 'earned'), ...array_column($year, 'commission')))
        <section class="wh-card wh-year">
            <div class="wh-row">
                <h2>{{ __('panel.this_year') }}</h2>
                <div class="wh-legend">
                    <span><i></i>{{ __('panel.earned') }} <b>{{ $cash(array_sum(array_column($year, 'earned'))) }}</b></span>
                    <span><i></i>{{ __('panel.commission') }} <b>{{ $cash(array_sum(array_column($year, 'commission'))) }}</b></span>
                </div>
            </div>
            <ul class="wh-bars">
                @foreach ($year as $month)
                    <li data-tip="{{ $words = __('panel.by_month_one', ['month' => $month['month'], 'earned' => $cash($month['earned']), 'commission' => $cash($month['commission'])]) }}">
                        <span class="wh-said">{{ $words }}</span>
                        <span class="wh-pair" aria-hidden="true"><i style="height:{{ round(max(0, 100 * $month['earned'] / $top), 1) }}%"></i><i style="height:{{ round(max(0, 100 * $month['commission'] / $top), 1) }}%"></i></span>
                        <small aria-hidden="true">{{ $month['short'] }}</small>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if (!$automatic && $money['available'] > 0 && $usable->isNotEmpty())
        <dialog class="wd-dialog wp-dialog" id="wm-withdraw" aria-labelledby="wm-withdraw-title">
            <form action="{{ route('vendor.wallet.withdraw-request') }}" data-send>
                @csrf
                <header><h2 id="wm-withdraw-title">{{ __('panel.withdraw') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <label class="wm-field"><span>{{ __('panel.withdraw_how_much', ['amount' => $exact]) }}</span>
                    <input type="text" name="amount" inputmode="decimal" autocomplete="off" required autofocus maxlength="14" dir="ltr" value="{{ str_replace(',', '', $exact) }}"></label>
                <div class="wm-chips">
                    <button type="button" data-amount="{{ number_format($money['available'], 2, '.', '') }}">{{ __('panel.withdraw_all') }}</button>
                    <button type="button" data-amount="{{ number_format(floor($money['available'] * 50) / 100, 2, '.', '') }}">{{ __('panel.withdraw_half') }}</button>
                </div>
                <fieldset class="wm-pick">
                    <legend>{{ __('panel.goes_to') }}</legend>
                    @foreach ($usable as $account)
                        <label><input type="radio" name="account" value="{{ $account->id }}" required @checked($loop->first)><span>{{ $called($account) }}</span></label>
                    @endforeach
                </fieldset>
                <p class="wp-about">{{ __('panel.withdraw_hint') }}</p>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.withdraw_send') }}</button>
            </form>
        </dialog>
    @endif

    @if ($money['pay'] && $gateways)
        <dialog class="wd-dialog wp-dialog" id="wm-pay" aria-labelledby="wm-pay-title">
            <form action="{{ route('vendor.wallet.make_payment') }}" method="post">
                @csrf
                <input type="hidden" name="store_id" value="{{ \App\CentralLogics\Helpers::get_store_id() }}">
                <header><h2 id="wm-pay-title">{{ __('panel.pay_title', ['amount' => $cash($money['held'])]) }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <fieldset class="wm-pick">
                    <legend>{{ __('panel.pay_with') }}</legend>
                    @foreach ($gateways as $gateway)
                        <label><input type="radio" name="payment_gateway" value="{{ $gateway['gateway'] }}" required @checked($loop->first)>
                            @if ($gateway['image'])<img src="{{ asset('storage/app/public/payment_modules/gateway_image/' . $gateway['image']) }}" alt="" height="24">@endif<span>{{ $gateway['title'] }}</span></label>
                    @endforeach
                </fieldset>
                <button class="wp-go">{{ __('panel.pay_go') }}</button>
            </form>
        </dialog>
    @endif
@endsection
