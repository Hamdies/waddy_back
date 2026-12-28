{{-- Which store (AD-5): to see its products, to add one, or to copy one of another store. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __("admin.items_pick_$for"))
@include('admin-views.products._files')
@section('content')
    <div class="mo as as-narrow">
        <div class="ao-head"><h1>{{ __("admin.items_pick_$for") }}</h1></div>
        @if ($item)<p class="wp-about">{{ __('admin.items_pick_copy_about', ['name' => $item->name]) }}</p>@endif
        <form class="wp-search mo-find" role="search"><input type="hidden" name="for" value="{{ $for }}">@if ($item)<input type="hidden" name="item" value="{{ $item->id }}">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.stores_find') }}" aria-label="{{ __('admin.stores_find') }}" autofocus></form>
        @if ($stores->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.stores_none') }}</p>
        @else
            <ul class="wh-card ap-pick">@foreach ($stores as $store)
                <li><a href="{{ $to($store->id) }}">@include('admin-views.stores._logo', ['name' => (string) $store->name, 'logo' => $store->getRawOriginal('logo') ? $store->logo_full_url : null])<span><b dir="auto">{{ $store->name }}</b><small>{{ StoreDesk::kind($store->module_id) }} · {{ $store->zone?->display_name ?: $store->zone?->name }}</small></span>{{ $icon('down') }}</a></li>
            @endforeach</ul>
            @include('vendor-views.money._pages', ['list' => $stores])
        @endif
    </div>
@endsection
