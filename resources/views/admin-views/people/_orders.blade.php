@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
@endphp
@if ($orders->isEmpty())
    <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.cust_no_orders') }}</p>
@else
    <section class="wh-card wm-list">
        <table class="wm-table">
            <thead><tr><th scope="col">{{ __('admin.col_order') }}</th><th scope="col">{{ __('admin.find_store') }}</th><th scope="col">{{ __('admin.col_when') }}</th><th scope="col">{{ __('admin.col_state') }}</th><th scope="col" class="wm-end">{{ __('admin.col_amount') }}</th></tr></thead>
            <tbody>@foreach ($orders as $order)
                <tr><td>@if ($mayOrder)<a class="wm-a" href="{{ route('admin.orders.show', $order->id) }}"><b><bdi>#{{ $order->id }}</bdi></b></a>@else<b><bdi>#{{ $order->id }}</bdi></b>@endif</td>
                    <td data-label="{{ __('admin.find_store') }}"><bdi>{{ $order->store?->name ?? '–' }}</bdi></td>
                    <td data-label="{{ __('admin.col_when') }}">{{ StoreOrderBoard::day($order->created_at) }}</td>
                    <td data-label="{{ __('admin.col_state') }}"><span class="wm-state" data-state="{{ ['delivered' => 'paid', 'canceled' => 'quiet', 'failed' => 'quiet', 'refunded' => 'quiet'][$order->order_status] ?? '' }}">{{ $state($order->order_status) }}</span></td>
                    <td class="wm-end" data-label="{{ __('admin.col_amount') }}"><b>{{ $cash($order->order_amount) }}</b></td></tr>
            @endforeach</tbody>
        </table>
        @include('vendor-views.money._pages', ['list' => $orders])
    </section>
@endif
