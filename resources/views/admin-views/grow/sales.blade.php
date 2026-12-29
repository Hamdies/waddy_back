{{-- Flash sales: products at a lower price for some hours (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet'];
@endphp
@section('title', __('admin.page_flash_sales'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_flash_sales') }}</h1><p class="al-about">{{ __('admin.sales_about') }}</p></div>
            @if ($may)<button type="button" class="wp-go as-new" data-open="gr-sale" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.sale_new') }}</button>@endif
        </div>
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.sales_zone_only') }}</p>@endunless
        @if ($sales->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.sales_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.word_name') }}</th><th scope="col">{{ __('panel.campaign_when') }}</th><th scope="col" class="wm-end">{{ __('admin.word_used_products') }}</th><th scope="col" class="wm-end">{{ __('admin.sale_sold') }}</th><th scope="col">{{ __('admin.offer_cost') }}</th><th scope="col">{{ __('admin.col_state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($sales as $sale)
                    @php($now = PromoDesk::state((bool) $sale->is_publish, $sale->start_date?->format('Y-m-d H:i:s'), $sale->end_date?->format('Y-m-d H:i:s')))
                    <tr>
                        <td><a class="gr-name" href="{{ route('admin.grow.sales.show', $sale->id) }}" dir="auto"><b>{{ PromoDesk::read(PromoDesk::words($sale, 'title')) }}</b></a><small>{{ StoreDesk::kind($sale->module_id) }}</small></td>
                        <td data-label="{{ __('panel.campaign_when') }}">{{ PromoDesk::span($sale) }}</td>
                        <td class="wm-end" data-label="{{ __('admin.word_used_products') }}">{{ number_format($sale->products_count) }}</td>
                        <td class="wm-end" data-label="{{ __('admin.sale_sold') }}">{{ number_format((int) $sale->sold) }}</td>
                        <td data-label="{{ __('admin.offer_cost') }}">{{ __('admin.sale_paid_by', ['part' => PromoDesk::number($sale->admin_discount_percentage)]) }}</td>
                        <td data-label="{{ __('admin.col_state') }}"><span class="wm-state" data-state="{{ $tone[$now] ?? '' }}">{{ __("panel.offer_state_$now") }}</span></td>
                        <td><div class="wg-acts">@if ($may && $now !== 'over')@include('vendor-views.grow._switch', ['url' => route('admin.grow.sales.turn', $sale->id), 'on' => $sale->is_publish, 'label' => __('admin.camp_switch', ['name' => $sale->title])])@endif<a class="wp-link" href="{{ route('admin.grow.sales.show', $sale->id) }}">{{ __('admin.sale_open') }}</a></div></td>
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $sales])
        @endif
    </div>
    @if ($may)@include('admin-views.grow._sale')@endif
@endsection
