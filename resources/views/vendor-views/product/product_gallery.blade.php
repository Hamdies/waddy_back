{{-- Products to start a new one from, where Waddy opened the gallery (RD-7). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreMenuService;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
@endphp

@section('title', __('panel.gallery'))

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush

@section('content')
    <div class="wp-head"><h1>{{ __('panel.gallery') }}</h1></div>
    <p class="wp-about">{{ __('panel.gallery_about') }}</p>
    <form class="wm-dates" role="search">
        <span class="wp-search wm-search">{{ $icon('search') }}<input type="search" name="search" value="{{ request('search') }}" placeholder="{{ __('panel.gallery_find') }}" aria-label="{{ __('panel.gallery_find') }}"></span>
        <label class="wm-field pg-kind"><select name="category_id" aria-label="{{ __('panel.add_category') }}" onchange="this.form.submit()"><option value="all">{{ __('panel.gallery_all') }}</option>@foreach ($categories as $one)<option value="{{ $one->id }}" @selected($category?->id === $one->id)>{{ $one->name }}</option>@endforeach</select></label>
    </form>
    @if ($items->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.approval_none_found') }}</p></section>
    @endif
    <ul class="wg-cards pg">
        @foreach ($items as $one)
            <li class="wh-card">
                <span class="pf-shot">@if (in_array((string) $one->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true)){{ $icon('camera') }}@else<img src="{{ $one->image_full_url }}" alt="" loading="lazy">@endif</span>
                <div><h2 dir="auto">{{ $one->name }}</h2><p class="wg-small">{{ $one->category?->name }}</p></div>
                <a class="wh-do" href="{{ route('vendor.item.edit', [$one->id, 'product_gellary' => 1]) }}">{{ __('panel.gallery_use') }}</a>
            </li>
        @endforeach
    </ul>
    @if ($items->count() >= 12)<p class="wg-small pg-more">{{ __('panel.gallery_more') }}</p>@endif
@endsection
