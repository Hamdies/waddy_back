{{-- Price and stock files that the till of a store makes (AD-5). See StoreFeedService. --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', translate('messages.feed_title'))
@include('admin-views.products._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head"><div><h1>{{ translate('messages.feed_title') }}</h1><p class="al-about">{{ translate('messages.feed_index_hint') }}</p></div>
            @if ($stores->isNotEmpty())<button type="button" class="wp-go as-new" data-open="al-feed">{{ $icon('plus') }}{{ translate('messages.feed_add_store') }}</button>@endif</div>
        @if ($feeds->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.feed_none') }}</p>
        @else
            <ul class="wh-card ap-pick al-feeds">@foreach ($feeds as $feed)
                @php $last = $lastFiles->get($feed->id); @endphp
                <li><a href="{{ route('admin.item.feeds.show', $feed->id) }}">@include('admin-views.stores._logo', ['name' => (string) $feed->store->name, 'logo' => $feed->store->getRawOriginal('logo') ? $feed->store->logo_full_url : null])
                    <span><b><bdi>{{ $feed->store->name }}</bdi></b><small>{{ translate('messages.feed_mode_' . $feed->mode) }}@if ($last) · {{ translate('messages.feed_last_file') }} {{ StoreOrderBoard::day($last->created_at) }}@endif @if ($feed->review_count) · {{ translate('messages.feed_to_review') }}: {{ number_format($feed->review_count) }}@endif</small></span>
                    @if ($last)@include('admin-views.store-feed._status', ['status' => $last->status])@endif{{ $icon('down') }}</a></li>
            @endforeach</ul>
        @endif
    </div>
    @if ($stores->isNotEmpty())
        <dialog class="wd-dialog wp-dialog wg-dialog" id="al-feed" aria-labelledby="al-feed-title"><form action="{{ route('admin.item.feeds.store') }}" data-send>
            @csrf
            <header><h2 id="al-feed-title">{{ translate('messages.feed_add_store') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('admin.find_store') }}</span><select name="store_id" required><option value="">{{ __('admin.word_store_pick') }}</option>@foreach ($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ translate('messages.feed_add_store') }}</button>
        </form></dialog>
    @endif
@endsection
