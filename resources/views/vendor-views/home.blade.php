@extends('layouts.vendor.next')

@section('title', __('panel.home'))

@php
    use App\Support\VendorDesign;
    $homeConfig = [
        'home' => route('vendor.home'),
        'reply' => route('vendor.review-reply', 'ID'),
        'switch' => route('vendor.item.menu.status'),
        'on' => __('panel.need_off_done'),
        'alert' => route('vendor.item.menu.low-alert'),
        'raised' => __('panel.need_alert_done'),
        'skip' => route('vendor.home.skip'),
    ];
@endphp

@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('home.css') }}">
@endpush

@section('content')
    <div id="wh-home">@include('vendor-views.partials._home')</div>

    <dialog class="wd-dialog wh-dialog" id="wh-reply" aria-labelledby="wh-reply-title">
        <form method="post">
            <header><h2 id="wh-reply-title">{{ __('panel.need_review_title') }}</h2><button type="button" class="wd-tool" data-close aria-label="{{ __('panel.close') }}">{{ VendorDesign::icon('close') }}</button></header>
            <blockquote><b></b><span></span><p></p></blockquote>
            <small>{{ __('panel.review_ready') }}</small><div class="wh-ready" data-ready></div>
            <label for="wh-words">{{ __('panel.need_review_words') }}</label>
            <textarea id="wh-words" name="reply" rows="4" maxlength="1000" required></textarea>
            <small>{{ __('panel.need_review_public') }}</small>
            <button class="wh-go">{{ __('panel.need_review_send') }}</button>
        </form>
    </dialog>

    <dialog class="wd-dialog wh-dialog" id="wh-paper" aria-labelledby="wh-paper-title">
        <form method="post" action="{{ route('vendor.document') }}">
            <header><h2 id="wh-paper-title"></h2><button type="button" class="wd-tool" data-close aria-label="{{ __('panel.close') }}">{{ VendorDesign::icon('close') }}</button></header>
            <input type="hidden" name="type">
            <label class="wh-file"><input type="file" name="file" accept=".jpg,.jpeg,.png,.webp,.heic,.pdf" required>{{ VendorDesign::icon('camera') }}<span data-empty="{{ __('panel.need_paper_choose') }}"></span></label>
            <small>{{ __('panel.need_paper_rules') }}</small>
            <button class="wh-go">{{ __('panel.need_paper_send') }}</button>
        </form>
    </dialog>
@endsection

@push('scripts')
    <script type="application/json" id="wh-config">@json($homeConfig)</script>
    <script src="{{ VendorDesign::asset('home.js') }}" defer></script>
@endpush
