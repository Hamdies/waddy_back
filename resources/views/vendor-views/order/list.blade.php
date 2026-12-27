@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $later = $status === 'scheduled';
    $search = trim((string) request('search'));
    $chips = array_merge(['all', 'delivered', 'canceled', 'refunded'], $forgotten || $status === 'unfinished' ? ['unfinished'] : []);
    $heading = __($later ? 'panel.orders_scheduled' : 'panel.orders_history');
    $states = ['pending' => 'new', 'confirmed' => 'accepted', 'accepted' => 'accepted', 'processing' => 'preparing', 'handover' => 'ready', 'picked_up' => 'way', 'delivered' => 'delivered', 'canceled' => 'canceled', 'failed' => 'failed', 'refund_requested' => 'refund_requested', 'refund_request_canceled' => 'delivered', 'refunded' => 'refunded'];
@endphp

@section('title', $heading)

@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('board.css') }}">
@endpush

@section('content')
    <div class="wb-head">
        <h1>{{ $heading }}</h1>
    </div>
    <div class="wh-tools">
        @if ($later)
            <span class="wh-chips">{{ __('panel.scheduled_about', ['min' => StoreOrderBoard::SCHEDULED_BEFORE]) }}</span>
        @else
            <nav class="wh-chips" aria-label="{{ __('panel.history_filter') }}">
                @foreach ($chips as $chip)
                    <a href="{{ route('vendor.order.list', array_filter(['status' => $chip, 'search' => $search])) }}" @if ($chip === $status) aria-current="page" @endif>{{ __("panel.orders_$chip") }}</a>
                @endforeach
            </nav>
        @endif
        <form class="wh-search" role="search">
            <input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.history_search') }}" aria-label="{{ __('panel.history_search') }}">
            <button class="wb-plain" aria-label="{{ __('panel.history_search_do') }}">{{ VendorDesign::icon('search') }}</button>
        </form>
        @if ($orders->total())
            <a class="wb-plain" href="{{ route('vendor.order.export', array_filter(['file_type' => 'excel', 'status' => $status, 'type' => 'order', 'search' => $search])) }}">{{ VendorDesign::icon('doc') }}{{ __('panel.export') }}</a>
        @endif
    </div>

    @if ($orders->isEmpty())
        <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($search ? 'panel.search_empty' : ($later ? 'panel.scheduled_none' : 'panel.history_none')) }}</p>
    @else
        <div class="wh-table">
            <table>
                <thead><tr>
                    <th scope="col">{{ __('panel.order') }}</th><th scope="col">{{ __($later ? 'panel.scheduled_for' : 'panel.history_when') }}</th><th scope="col">{{ __('panel.customer') }}</th>
                    <th scope="col">{{ __('panel.bill_total') }}</th><th scope="col" class="wh-wide">{{ __('panel.history_how') }}</th><th scope="col">{{ __('panel.history_state') }}</th>
                </tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php($state = $states[$order->order_status] ?? null)
                        <tr>
                            <td><a href="{{ route('vendor.order.details', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a></td>
                            <td>{{ StoreOrderBoard::day($later ? $order->schedule_at : $order->created_at) }}</td>
                            <td>{{ $order->customer ? trim($order->customer->f_name . ' ' . $order->customer->l_name) : __('panel.board_guest') }}</td>
                            <td>{{ StoreOrderBoard::money($order->order_amount) }}<small>{{ __($order->payment_method === 'cash_on_delivery' ? 'panel.board_cash' : 'panel.board_card') }}</small></td>
                            <td class="wh-wide">{{ __($order->order_type === 'take_away' ? 'panel.board_pickup' : 'panel.board_delivery') }}</td>
                            <td><span class="wb-time @if (in_array($state, ['canceled', 'failed', 'refunded'], true)) wh-bad @endif">{{ $state ? __("panel.state_$state") : translate($order->order_status) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <nav class="wh-pages" aria-label="{{ __('panel.pages', ['name' => $heading]) }}">
                @if ($orders->previousPageUrl())<a class="wb-plain" rel="prev" href="{{ $orders->previousPageUrl() }}">{{ __($later ? 'panel.previous_page' : 'panel.newer') }}</a>@endif
                <span>{{ __('panel.page_of', ['page' => $orders->currentPage(), 'pages' => $orders->lastPage()]) }}</span>
                @if ($orders->nextPageUrl())<a class="wb-plain" rel="next" href="{{ $orders->nextPageUrl() }}">{{ __($later ? 'panel.next_page' : 'panel.older') }}</a>@endif
            </nav>
        @endif
    @endif
@endsection
