{{-- What Waddy sent by itself, and what is on its way (RD-4). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreMoney;
    use App\Services\StoreOrderBoard;
    $cash = fn ($amount) => StoreOrderBoard::money($amount);
    $states = ['pending' => 'waiting', 'completed' => 'paid', 'canceled' => 'refused'];
@endphp

@section('title', __('panel.payouts'))

@include('vendor-views.money._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.payouts') }}</h1>
    @include('vendor-views.money._dates', ['choices' => ['all', 'month', 'quarter', 'year'], 'keep' => ['status' => $status], 'file' => 'vendor.report.disbursement-report-export'])

    <div class="wm-tiles wh-first">
        @foreach ($states as $key => $state)
            <section class="wh-card @if ($loop->first) wh-today @endif"><h2>{{ __("panel.payout_$key") }}</h2><strong>{{ $cash($totals[$key] ?? 0) }}</strong>
                @if ($key === 'pending' && ($money['automatic']['days'] ?? 0))<small>{{ __('panel.auto_days', ['days' => $money['automatic']['days']]) }}</small>@endif</section>
        @endforeach
    </div>

    <section class="wh-card wm-list">
        <div class="wm-over"><h2>{{ __('panel.payouts_each') }}</h2>
            <nav class="wm-chips" aria-label="{{ __('panel.history_state') }}">
                @foreach ([null, ...array_keys($states)] as $key)
                    <a href="{{ route('vendor.report.disbursement-report', $range->query() + array_filter(['status' => $key])) }}" @if ($status === $key) aria-current="true" @endif>{{ __($key ? "panel.payout_$key" : 'panel.show_all') }}</a>
                @endforeach
            </nav>
        </div>
        @if ($payouts->isEmpty())
            <p class="wm-none">{{ __($money['automatic'] ? 'panel.payouts_none' : 'panel.payouts_manual') }}</p>
        @else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.payout') }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col">{{ __('panel.payout_to') }}</th><th scope="col">{{ __('panel.history_state') }}</th><th scope="col" class="wm-end">{{ __('panel.payout_amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($payouts as $row)
                        <tr>
                            <td><b><bdi>#{{ $row->disbursement_id }}</bdi></b></td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($row->created_at) }}</td>
                            <td data-label="{{ __('panel.payout_to') }}">{{ $row->withdraw_method ? trim($row->withdraw_method->method_name . ' ' . StoreMoney::ending($row->withdraw_method->method_fields)) : '–' }}</td>
                            <td data-label="{{ __('panel.history_state') }}"><span class="wm-state" data-state="{{ $states[$row->status] ?? 'waiting' }}">{{ __("panel.payout_$row->status") }}</span></td>
                            <td class="wm-end" data-label="{{ __('panel.payout_amount') }}"><b>{{ $cash($row->disbursement_amount) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $payouts])
        @endif
    </section>
@endsection
