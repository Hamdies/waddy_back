{{-- Tax on the store's orders (RD-4). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    $cash = fn ($amount) => StoreOrderBoard::money($amount);
@endphp

@section('title', __('panel.tax'))

@include('vendor-views.money._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.tax') }}</h1>
    @include('vendor-views.money._dates', ['choices' => ['today', 'week', 'month', 'quarter', 'year', 'all'], 'keep' => ['search' => $search], 'file' => 'vendor.report.vendorTaxExport'])

    <div class="wm-tiles wh-first">
        <section class="wh-card wh-today"><h2>{{ __('panel.tax_total') }}</h2><strong>{{ $cash($summary->total_tax) }}</strong></section>
        <section class="wh-card"><h2>{{ __('panel.tax_on') }}</h2><strong>{{ $cash($summary->total_order_amount) }}</strong><small>{{ __('panel.orders_count', ['count' => $summary->total_orders]) }}</small></section>
        @foreach ($names as $name)
            <section class="wh-card"><h2>{{ $name->tax_name }} <bdi>{{ round((float) $name->tax_label, 2) }}%</bdi></h2><strong>{{ $cash($name->total_tax) }}</strong></section>
        @endforeach
    </div>

    <section class="wh-card wm-list">
        <div class="wm-over"><h2>{{ __('panel.orders') }}</h2>@include('vendor-views.money._search')</div>
        @if ($orders->isEmpty())
            <p class="wm-none">{{ __($search ? 'panel.search_empty' : 'panel.history_none') }}</p>
        @else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.order') }}</th><th scope="col">{{ __('panel.history_when') }}</th><th scope="col" class="wm-end">{{ __('panel.bill_total') }}</th><th scope="col" class="wm-end">{{ __('panel.bill_tax') }}</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td>@if ($canOrders)<a class="wm-a" href="{{ route('vendor.order.details', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@else<b><bdi>#{{ $order->id }}</bdi></b>@endif</td>
                            <td data-label="{{ __('panel.history_when') }}">{{ StoreOrderBoard::day($order->created_at) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.bill_total') }}">{{ $cash($order->order_amount) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.bill_tax') }}"><b>{{ $cash($order->total_tax_amount) }}</b>
                                @if ($order->orderTaxes->unique('tax_name')->count() > 1)@foreach ($order->orderTaxes->groupBy('tax_name') as $name => $parts)<small>{{ $name }}: {{ $cash($parts->sum('tax_amount')) }}</small>@endforeach @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $orders])
        @endif
    </section>
@endsection
