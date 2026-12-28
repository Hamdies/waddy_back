{{-- Cash that riders and stores hold for Waddy (AD-4). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\MoneyController;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::exact(...);
    $file = ['who' => $who, 'show' => $taken ? 'taken' : null, 'q' => $typed];
@endphp
@section('title', __('admin.tab_cash'))
@include('admin-views.money._files')
@section('content')
    <div class="mo" id="ao-list">
        <div class="ao-head">
            <h1>{{ __('admin.tab_cash') }}</h1>
            <nav class="ao-seg mo-who" aria-label="{{ __('admin.cash_who') }}">
                @foreach (['rider', 'store'] as $each)<a href="{{ route('admin.money.cash', ['who' => $each]) }}" @if ($each === $who) aria-current="true" @endif>{{ __("admin.pay_{$each}s") }} <b>{{ $totals[$each]['count'] }}</b></a>@endforeach
            </nav>
        </div>
        <div class="wm-tiles wh-first">
            <section class="wh-card wh-today"><h2>{{ __("admin.cash_total_$who") }}</h2><strong>{{ $cash($totals[$who]['sum']) }}</strong><small>{{ __("admin.cash_people_$who", ['count' => $totals[$who]['count']]) }}</small></section>
            <section class="wh-card"><h2>{{ __('admin.cash_limit') }}</h2><strong>{{ $limit === null ? __('admin.cash_no_limit') : $cash($limit) }}</strong><small>{{ __($limit === null ? 'admin.cash_no_limit_about' : "admin.cash_limit_$who") }}</small></section>
        </div>
        <section class="wh-card wm-list">
            <div class="wm-over">
                <nav class="wm-chips" aria-label="{{ __('panel.history_filter') }}">
                    <a href="{{ route('admin.money.cash', ['who' => $who]) }}" @unless ($taken) aria-current="true" @endunless>{{ __('admin.cash_now') }}</a>
                    <a href="{{ route('admin.money.cash', ['who' => $who, 'show' => 'taken']) }}" @if ($taken) aria-current="true" @endif>{{ __('admin.cash_taken') }}</a>
                </nav>
                @unless ($taken)
                    <form class="wp-search wm-search" role="search"><input type="hidden" name="who" value="{{ $who }}">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __("admin.pay_find_$who") }}" aria-label="{{ __("admin.pay_find_$who") }}"></form>
                @endunless
                <a class="wp-plain" href="{{ route('admin.money.cash.file', array_filter($file)) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </div>
            @if ($rows->isEmpty())
                <p class="wm-none">{{ __($typed !== '' ? 'panel.search_empty' : ($taken ? 'admin.cash_none_taken' : "admin.cash_none_$who")) }}</p>
            @elseif ($taken)
                <table class="wm-table">
                    <thead><tr><th scope="col">{{ __("admin.find_$who") }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col">{{ __('admin.money_way') }}</th><th scope="col">{{ __('admin.money_by') }}</th><th scope="col" class="wm-end">{{ __('admin.cash_before') }}</th><th scope="col" class="wm-end">{{ __('panel.payout_amount') }}</th></tr></thead>
                    <tbody>@foreach ($rows as $row)
                        <tr><td><b dir="auto">{{ $names[$row->from_id] ?? "#$row->from_id" }}</b></td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($row->created_at) }}</td>
                            <td data-label="{{ __('admin.money_way') }}">{{ MoneyController::way($row->method) }}@if ($row->ref)<small dir="auto">{{ $row->ref }}</small>@endif</td>
                            <td data-label="{{ __('admin.money_by') }}">{{ $by[$row->admin_id] ?? '–' }}</td>
                            <td class="wm-end" data-label="{{ __('admin.cash_before') }}">{{ $cash($row->current_balance) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.payout_amount') }}"><b>{{ $cash($row->amount) }}</b></td></tr>
                    @endforeach</tbody>
                </table>
            @else
                <table class="wm-table">
                    <thead><tr><th scope="col">{{ __("admin.find_$who") }}</th><th scope="col">{{ __('admin.cash_last') }}</th><th scope="col" class="wm-end">{{ __('admin.cash_holds') }}</th><th scope="col"><span class="wh-said">{{ __('admin.cash_take') }}</span></th></tr></thead>
                    <tbody>@foreach ($rows as $row)
                        <tr data-key="{{ $who }}-{{ $row['ref'] }}"><td><b dir="auto">{{ $row['name'] }}</b>@if ($row['phone'])<small><a class="wm-a" href="tel:{{ $row['phone'] }}"><bdi>{{ $row['phone'] }}</bdi></a></small>@endif</td>
                            <td data-label="{{ __('admin.cash_last') }}">{{ $row['last'] ? StoreOrderBoard::day($row['last']) : __('admin.cash_never') }}</td>
                            <td class="wm-end" data-label="{{ __('admin.cash_holds') }}"><b>{{ $cash($row['cash']) }}</b>@if ($row['over'])<small class="wp-bad">{{ __('admin.cash_is_over') }}</small>@endif</td>
                            <td class="wm-end mo-take"><button type="button" class="wb-plain" data-take="{{ json_encode(['id' => $row['ref'], 'name' => $row['name'], 'amount' => $row['cash'], 'holds' => __('admin.cash_holds_now', ['amount' => $cash($row['cash'])])]) }}">{{ __('admin.cash_take') }}</button></td></tr>
                    @endforeach</tbody>
                </table>
            @endif
            @include('vendor-views.money._pages', ['list' => $rows])
        </section>
    </div>
    <dialog class="wd-dialog wp-dialog mo-dialog" id="mo-take" aria-labelledby="mo-take-name">
        <header><h2 id="mo-take-name" dir="auto"></h2><button type="button" class="wp-x" data-shut aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
        <p class="wp-about" data-holds></p>
        <form data-act="{{ route('admin.money.cash.collect') }}">
            <input type="hidden" name="who" value="{{ $who }}"><input type="hidden" name="id"><input type="hidden" name="once">
            @include('admin-views.money._amount')
            <button class="wp-go">{{ __('admin.cash_take') }}</button>
        </form>
    </dialog>
@endsection
