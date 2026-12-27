{{-- Discounts and deliveries the store paid for (RD-4). --}}
@extends('layouts.vendor.next')

@php
    use App\Http\Controllers\Vendor\ReportController;
    use App\Services\StoreOrderBoard;
    $cash = fn ($amount) => StoreOrderBoard::money($amount);
@endphp

@section('title', __('panel.expenses'))

@include('vendor-views.money._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.expenses') }}</h1>
    @include('vendor-views.money._dates', ['choices' => ['today', 'week', 'month', 'quarter', 'year', 'all'], 'keep' => ['search' => $search], 'file' => 'vendor.report.expense-export'])

    <div class="wm-tiles wh-first">
        <section class="wh-card wh-today"><h2>{{ __('panel.expenses_total') }}</h2><strong>{{ $cash($types->sum('amount')) }}</strong></section>
        @foreach ($types as $type)
            <section class="wh-card"><h2>{{ ReportController::expense($type->type) }}</h2><strong>{{ $cash($type->amount) }}</strong><small>{{ __('panel.times', ['count' => $type->times]) }}</small></section>
        @endforeach
    </div>

    <section class="wh-card wm-list">
        <div class="wm-over"><h2>{{ __('panel.expenses_each') }}</h2>@include('vendor-views.money._search')</div>
        @if ($expenses->isEmpty())
            <p class="wm-none">{{ __($search ? 'panel.search_empty' : 'panel.expenses_none') }}</p>
        @else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.order') }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col">{{ __('panel.expense_type') }}</th><th scope="col" class="wm-end">{{ __('panel.expense_amount') }}</th></tr></thead>
                <tbody>
                    @foreach ($expenses as $row)
                        <tr>
                            <td>@if ($row->order_id && $canOrders)<a class="wm-a" href="{{ route('vendor.order.details', $row->order_id) }}"><bdi>#{{ $row->order_id }}</bdi></a>@elseif ($row->order_id)<b><bdi>#{{ $row->order_id }}</bdi></b>@else – @endif</td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($row->created_at) }}</td>
                            <td data-label="{{ __('panel.expense_type') }}">{{ ReportController::expense($row->type) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.expense_amount') }}"><b>{{ $cash($row->amount) }}</b></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $expenses])
        @endif
    </section>
@endsection
