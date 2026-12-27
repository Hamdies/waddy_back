{{-- The store's products in Waddy's flash sales (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    use Illuminate\Support\Carbon;
    $state = function ($row) {
        $sale = $row->flashSale;
        return match (true) {
            $sale->end_date && Carbon::parse($sale->end_date)->isPast() => 'over',
            $row->available_stock <= 0 => 'gone',
            $sale->start_date && Carbon::parse($sale->start_date)->isFuture() => 'soon',
            default => $sale->is_publish && $row->status ? 'running' : 'over',
        };
    };
    $tone = ['running' => 'paid', 'soon' => ''];
@endphp

@section('title', __('panel.flash_sales'))

@include('vendor-views.grow._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.flash_sales') }}</h1>
    <p class="wp-about">{{ __('panel.flash_lead') }}</p>
    @if ($items->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.flash_none') }}</p></section>
    @else
        <section class="wh-card wm-list">
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.col_product') }}</th><th scope="col">{{ __('panel.campaign_when') }}</th><th scope="col" class="wm-end">{{ __('panel.flash_price') }}</th><th scope="col" class="wm-end">{{ __('panel.flash_sold') }}</th><th scope="col">{{ __('panel.coupon_state') }}</th></tr></thead>
                <tbody>
                    @foreach ($items as $row)
                        @php($now = $state($row))
                        <tr>
                            <td><b>{{ $row->item?->name }}</b><small>{{ $row->flashSale->title }}</small></td>
                            <td data-label="{{ __('panel.campaign_when') }}">{{ __('panel.off_dates', ['from' => OfferWords::day($row->flashSale->start_date), 'to' => OfferWords::day($row->flashSale->end_date)]) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.flash_price') }}"><span><b>{{ StoreOrderBoard::money($row->price - $row->discount_amount) }}</b>@if ($row->discount_amount > 0)<small><s>{{ StoreOrderBoard::money($row->price) }}</s></small>@endif</span></td>
                            <td class="wm-end" data-label="{{ __('panel.flash_sold') }}">{{ __('panel.coupon_used_of', ['count' => $row->sold, 'total' => $row->stock]) }}</td>
                            <td data-label="{{ __('panel.coupon_state') }}"><span class="wm-state" data-state="{{ $tone[$now] ?? 'quiet' }}">{{ __("panel.flash_$now") }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $items])
        </section>
    @endif
@endsection
