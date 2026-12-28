{{-- New products and changes that wait for Waddy (RD-7). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreMenuService;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
@endphp

@section('title', __('panel.items_pending'))

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush

@section('content')
    <div class="wp-head"><h1>{{ __('panel.items_pending') }}</h1></div>
    <p class="wp-about">{{ __('panel.approval_about') }}</p>
    @if ($items->total() > 10 || $search !== '')
        <form class="wp-search wm-search ws-find" role="search">{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.approval_find') }}" aria-label="{{ __('panel.approval_find') }}"></form>
    @endif
    @if ($items->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($search === '' ? 'panel.approval_none' : 'panel.approval_none_found') }}</p></section>
    @else
        <ul class="wg-list">
            @foreach ($items as $one)
                @php($isNew = !$one->item || !$one->item->is_approved)
                <li class="wh-card">
                    <div class="pw">
                        <span class="pf-shot">@if (in_array((string) $one->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true)){{ $icon('camera') }}@else<img src="{{ $one->image_full_url }}" alt="" loading="lazy">@endif</span>
                        <div><h2 dir="auto">{{ $one->name }}</h2><p class="wg-small">{{ __($isNew ? 'panel.approval_is_new' : 'panel.approval_is_change') }} · <bdi>{{ \App\CentralLogics\Helpers::format_currency($one->price) }}</bdi> · <bdi>{{ $one->updated_at?->locale(app()->getLocale())->diffForHumans() }}</bdi></p></div>
                        <span class="wm-state" data-state="{{ $one->is_rejected ? 'refused' : '' }}">{{ __($one->is_rejected ? 'panel.approval_refused' : 'panel.approval_waits') }}</span>
                    </div>
                    @if ($one->is_rejected)<p class="pf-note" data-tone="bad">{{ $one->note ?: __('panel.approval_no_reason') }}</p>@endif
                    <div class="wg-acts">
                        <form action="{{ route('vendor.item.delete', $isNew && $one->item_id ? $one->item_id : $one->id) }}" data-send data-ask="{{ __($isNew ? 'panel.approval_drop_new' : 'panel.approval_drop_change', ['name' => $one->name]) }}">@csrf @method('DELETE')@if (!$isNew || !$one->item_id)<input type="hidden" name="temp_product" value="1">@endif<button class="wp-link wp-bad">{{ __('panel.approval_drop') }}</button></form>
                        <a class="wh-do" href="{{ route('vendor.item.edit', [$one->id, 'temp_product' => 1]) }}">{{ __($one->is_rejected ? 'panel.approval_again' : 'panel.edit') }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
        @include('vendor-views.money._pages', ['list' => $items])
    @endif
@endsection
