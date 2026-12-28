{{-- One store (AD-5): what is wrong, its numbers, and everything Waddy can change about it. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tone = ['on' => '', 'paused' => 'soon', 'off' => 'late'][$state];
@endphp
@section('title', $store->name)
@include('admin-views.stores._files', ['map' => $tab === 'page'])
@section('content')
    <div class="mo as">
        <div class="as-head">
            @include('admin-views.stores._logo', ['name' => (string) $store->name, 'logo' => $store->getRawOriginal('logo') ? $store->logo_full_url : null])
            <div><h1 dir="auto">{{ $store->name }}</h1><p><span class="wb-time" data-tone="{{ $tone }}">{{ __("admin.store_is_$state") }}</span> <span>{{ \App\Services\AdminPanel\StoreDesk::kind($store->module_id) }}@if ($store->zone) · {{ $store->zone->display_name ?: $store->zone->name }}@endif · <bdi>#{{ $store->id }}</bdi></span></p></div>
            <div class="as-do">
                @if ($store->phone)<a class="wb-square ao-call" href="tel:{{ $store->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                @if ($store->status)
                    <form action="{{ route('admin.stores.open', $store->id) }}" data-send @if ($store->active) data-ask="{{ __('admin.store_close_sure', ['name' => $store->name]) }}" @endif>@csrf<input type="hidden" name="on" value="{{ $store->active ? 0 : 1 }}"><button @class(['wb-plain' => $store->active, 'wp-go' => !$store->active])>{{ __($store->active ? 'admin.store_close' : 'admin.open_store') }}</button></form>
                @else
                    <form action="{{ route('admin.stores.status', $store->id) }}" data-send>@csrf<input type="hidden" name="on" value="1"><button class="wp-go">{{ __('admin.store_on') }}</button></form>
                @endif
            </div>
        </div>
        <nav class="ao-seg as-tabs" aria-label="{{ $store->name }}">
            @foreach ($tabs as $each)<a href="{{ route('admin.stores.show', [$store->id, $each === 'overview' ? null : $each]) }}" @if ($each === $tab) aria-current="page" @endif>{{ __("admin.store_tab_$each") }}</a>@endforeach
        </nav>
        @include("admin-views.stores._$tab")
    </div>
@endsection
