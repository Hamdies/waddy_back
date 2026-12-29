{{-- The catalogue (AD-5): one entry per real product, shown by every store that sells it. --}}
@extends('layouts.admin.next')
@php
    use App\CentralLogics\Helpers;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_catalogue'))
@include('admin-views.products._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_catalogue') }}</h1><p class="al-about">{{ translate('messages.catalog_index_hint') }}</p></div>
            <a class="wp-go as-new" href="{{ route('admin.item.catalog.create') }}">{{ $icon('plus') }}{{ __('admin.cat_new') }}</a>
        </div>
        @if ($counts['drifted'])
            <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_catalogue') }}">@foreach ($counts as $each => $many)<a href="{{ route('admin.item.catalog.index', array_filter(['drifted' => $each === 'drifted' ? 1 : null, 'q' => $typed])) }}" @if ($each === $show) aria-current="page" @endif>{{ $each === 'all' ? __('admin.rev_show_all') : translate('messages.catalog_drifted') }} <b>{{ number_format($many) }}</b></a>@endforeach</nav>
            @if ($show === 'drifted')<p class="al-only">{{ __('admin.cat_drifted_about') }}</p>@endif
        @endif
        <div class="mo-filter"><form data-filter role="search">
            @if ($show === 'drifted')<input type="hidden" name="drifted" value="1">@endif
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ translate('messages.catalog_search_placeholder') }}" aria-label="{{ translate('messages.catalog_search_placeholder') }}"></label>
        </form></div>
        @if ($products->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.word_none') }}</p>
        @else
            <div class="wp-card ap-list al-list"><table class="wp-table">
                <thead><tr><th>{{ __('panel.col_product') }}</th><th class="wp-number">{{ translate('messages.catalog_from_price') }}</th><th class="wp-number">{{ __('admin.word_used_stores') }}</th></tr></thead>
                <tbody>@foreach ($products as $product)
                    <tr>
                        <td class="wp-product"><div>
                            <span class="wp-photo" data-tone="{{ $product->id % 4 }}">@if ($product->image)<img src="{{ $product->image_full_url }}" alt="" width="48" height="48" loading="lazy">@else{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}@endif</span>
                            <div class="wp-words"><a href="{{ route('admin.item.catalog.edit', $product->id) }}"><bdi>{{ $product->called() }}</bdi></a>
                                <small>@if (!$product->status)<span class="wp-warm">{{ __('admin.item_is_off') }}</span> · @endif<bdi>{{ $product->category?->name }}</bdi>@if ($product->barcode) · <bdi>{{ $product->barcode }}</bdi>@endif</small></div>
                        </div></td>
                        <td class="wp-number">@if ($product->listings_count)<small class="al-label">{{ translate('messages.catalog_from_price') }}</small> <bdi>{{ Helpers::format_currency($product->listings_min_price) }}</bdi>@endif</td>
                        <td class="wp-number"><small class="al-label">{{ __('admin.word_used_stores') }}</small> {{ number_format($product->listings_count) }}</td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @include('vendor-views.money._pages', ['list' => $products])
        @endif
    </div>
@endsection
