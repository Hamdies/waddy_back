{{-- The store's own pictures in the app (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
@endphp

@section('title', __('panel.banners'))

@include('vendor-views.grow._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.banners') }}</h1>
        <button type="button" class="wp-go" data-open="wg-banner" data-fill="{}">{{ $icon('plus') }}{{ __('panel.banner_new') }}</button>
    </div>
    <p class="wp-about">{{ __('panel.banners_lead') }}</p>

    @if ($banners->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.banner_none') }}</p></section>
    @endif
    <ul class="wg-cards wg-wide">
        @foreach ($banners as $banner)
            <li class="wh-card">
                <img class="wg-picture" src="{{ $banner->image_full_url }}" alt="" loading="lazy" style="aspect-ratio: 3">
                <div class="wg-top"><div><h2>{{ $banner->title }}</h2>@if ($banner->default_link)<p><bdi>{{ $banner->default_link }}</bdi></p>@endif</div>
                    @include('vendor-views.grow._switch', ['url' => route('vendor.banner.status_update', $banner->id), 'on' => $banner->status, 'label' => __('panel.banner_switch', ['name' => $banner->title])])</div>
                <div class="wm-row">
                    <button type="button" class="wp-plain" data-open="wg-banner" data-fill="{{ json_encode(['title' => $banner->title, 'default_link' => (string) $banner->default_link]) }}" data-pictures="{{ json_encode(['image' => $banner->image_full_url]) }}" data-action="{{ route('vendor.banner.update', $banner->id) }}" data-title="{{ __('panel.banner_edit') }}">{{ __('panel.edit') }}</button>
                    <form action="{{ route('vendor.banner.delete', $banner->id) }}" data-send data-ask="{{ __('panel.banner_delete_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                </div>
            </li>
        @endforeach
    </ul>
    @include('vendor-views.money._pages', ['list' => $banners])

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-banner" aria-labelledby="wg-banner-title">
        <form action="{{ route('vendor.banner.store') }}" data-send novalidate>
            @csrf
            <header><h2 id="wg-banner-title">{{ __('panel.banner_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.banner_picture'), 'about' => __('panel.banner_picture_about'), 'ratio' => 3])
            <label class="wm-field"><span>{{ __('panel.banner_name') }}</span><input name="title" maxlength="191" required dir="auto"></label>
            <label class="wm-field"><span>{{ __('panel.banner_link') }} <small>{{ __('panel.optional') }}</small></span><input type="url" name="default_link" maxlength="255" dir="ltr" placeholder="https://"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.banner_save') }}</button>
        </form>
    </dialog>
@endsection
