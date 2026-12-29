{{-- One flash sale and its products (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet'];
    $words = PromoDesk::words($sale, 'title');
    $name = PromoDesk::read($words);
    $now = PromoDesk::state((bool) $sale->is_publish, $sale->start_date?->format('Y-m-d H:i:s'), $sale->end_date?->format('Y-m-d H:i:s'));
    $fill = ['title_en' => $words['en'], 'title_ar' => $words['ar'], 'module' => (string) $sale->module_id, 'start_date' => $sale->start_date?->toDateString(), 'from_time' => $sale->start_date?->format('H:i'), 'end_date' => $sale->end_date?->toDateString(), 'until_time' => $sale->end_date?->format('H:i'), 'share' => PromoDesk::number($sale->admin_discount_percentage)];
    $new = ['kind' => 'percent', 'discount' => '', 'stock' => ''];
@endphp
@section('title', $name)
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <a class="wp-link gr-back" href="{{ route('admin.grow.sales') }}">{{ __('admin.page_flash_sales') }}</a>
        <div class="ao-head">
            <div><h1 dir="auto">{{ $name }}</h1><p class="al-about">{{ PromoDesk::span($sale) }}</p>
                <p class="gr-tags pe-gap"><span class="wm-state" data-state="{{ $tone[$now] ?? '' }}">{{ __("panel.offer_state_$now") }}</span><span>{{ StoreDesk::kind($sale->module_id) }}</span><span>{{ __('admin.sale_paid_by', ['part' => PromoDesk::number($sale->admin_discount_percentage)]) }}</span></p></div>
            @if ($now !== 'over')<button type="button" class="wp-go as-new" data-open="gr-item" data-fill="{{ json_encode($new) }}">{{ $icon('plus') }}{{ __('admin.sale_add_item') }}</button>@endif
        </div>
        @if ($may)
            <div class="wm-row gr-sale">
                @if ($now !== 'over')<span class="gr-on">@include('vendor-views.grow._switch', ['url' => route('admin.grow.sales.turn', $sale->id), 'on' => $sale->is_publish, 'label' => __('admin.sale_shown')])<b>{{ __('admin.sale_shown') }}</b></span>@endif
                <button type="button" class="wp-link" data-open="gr-sale" data-fill="{{ json_encode($fill) }}" data-action="{{ route('admin.grow.sales.save', $sale->id) }}" data-title="{{ __('admin.sale_edit') }}">{{ __('panel.edit') }}</button>
                <form action="{{ route('admin.grow.sales.drop', $sale->id) }}" data-send data-ask="{{ __('admin.sale_drop_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
            </div>
        @endif
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($may ? 'admin.sale_no_items' : 'admin.sale_no_items_zone') }}</p>
        @else
            <section class="wh-card wm-list pe-gap"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.col_product') }}</th><th scope="col">{{ __('admin.sale_discount') }}</th><th scope="col" class="wm-end">{{ __('panel.campaign_price') }}</th><th scope="col" class="wm-end">{{ __('admin.sale_sold') }}</th><th scope="col" class="wm-end">{{ __('admin.sale_left') }}</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    @php($title = $row->item?->name ?? __('admin.sale_item_missing'))
                    <tr>
                        <td><b dir="auto">{{ $title }}</b><small dir="auto">{{ $row->item?->store?->name }}</small>@if ($row->available_stock < 1)<small class="wp-bad">{{ __('admin.sale_item_out') }}</small>@endif</td>
                        <td data-label="{{ __('admin.sale_discount') }}">{{ $row->discount_type === 'percent' ? PromoDesk::number($row->discount) . '%' : StoreOrderBoard::exact($row->discount) }}</td>
                        <td class="wm-end" data-label="{{ __('panel.campaign_price') }}">@if ($row->item){{ StoreOrderBoard::exact(max(0, PromoDesk::price($row, (float) $row->item->price))) }}<small><s>{{ StoreOrderBoard::exact((float) $row->item->price) }}</s></small>@else – @endif</td>
                        <td class="wm-end" data-label="{{ __('admin.sale_sold') }}">{{ number_format($row->sold) }}</td>
                        <td class="wm-end" data-label="{{ __('admin.sale_left') }}">{{ __('admin.sale_left_of', ['left' => number_format(max(0, $row->available_stock)), 'all' => number_format($row->stock)]) }}</td>
                        <td><div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.sales.item.turn', [$sale->id, $row->id]), 'on' => $row->status, 'label' => __('admin.camp_switch', ['name' => $title])])
                            @if ($row->item)<button type="button" class="wp-link" data-open="gr-row" data-fill="{{ json_encode(['kind' => $row->discount_type === 'percent' ? 'percent' : 'amount', 'discount' => PromoDesk::number($row->discount), 'stock' => (string) $row->stock]) }}" data-action="{{ route('admin.grow.sales.item.save', [$sale->id, $row->id]) }}" data-title="{{ $title }}">{{ __('panel.edit') }}</button>@endif
                            <form action="{{ route('admin.grow.sales.item.drop', [$sale->id, $row->id]) }}" data-send data-ask="{{ __('admin.sale_item_drop_ask', ['name' => $title]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('admin.camp_out') }}</button></form></div></td>
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
    @if ($may)@include('admin-views.grow._sale', ['kinds' => StoreDesk::kinds()])@endif
    @foreach (['gr-item' => route('admin.grow.sales.item.add', $sale->id), 'gr-row' => ''] as $id => $to)
        <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
            <form action="{{ $to }}" data-send novalidate>
                @csrf
                <header><h2 id="{{ $id }}-title" dir="auto">{{ __('admin.sale_add_item') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                @if ($to)@include('admin-views.grow._pick', ['what' => 'products', 'name' => 'product', 'label' => __('admin.find_product'), 'one' => true, 'about' => __('admin.sale_item_about', ['kind' => StoreDesk::kind($sale->module_id)])])@endif
                <fieldset class="wg-seg"><legend>{{ __('admin.sale_discount') }}</legend>
                    @foreach (['percent', 'amount'] as $kind)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($kind === 'percent')><span>{{ __("admin.sale_$kind") }}</span></label>@endforeach
                </fieldset>
                <div class="wg-pair">
                    <label class="wm-field"><span data-for="percent">{{ __('admin.sale_how_percent') }}</span><span data-for="amount">{{ __('admin.sale_how_amount') }}</span><input name="discount" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.sale_stock') }}</span><input name="stock" inputmode="numeric" maxlength="7" dir="ltr" autocomplete="off"></label>
                </div>
                <p class="wg-small">{{ __('admin.sale_stock_about') }}</p>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.save') }}</button>
            </form>
        </dialog>
    @endforeach
@endsection
