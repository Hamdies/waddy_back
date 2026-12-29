{{-- Two entries of the catalogue that are one real product (AD-5): find the second, see what will happen, merge. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $more = []) => route('admin.item.catalog.merge-preview', [$survivor->id] + $more);
@endphp
@section('title', translate('messages.catalog_merge_duplicate'))
@include('admin-views.products._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">@endpush
@section('content')
    <div class="mo as as-narrow al">
        <div class="ao-head"><div><h1>{{ translate('messages.catalog_merge_duplicate') }}</h1><p class="al-about">{{ translate('messages.catalog_merge_hint') }}</p></div></div>
        <section class="wh-card ws-card"><h2>{{ __('admin.cat_stays') }}</h2>@include('admin-views.catalog._one', ['one' => $survivor, 'to' => route('admin.item.catalog.edit', $survivor->id)])</section>
        @if ($loser)
            <section class="wh-card ws-card al-gap">
                <div class="wg-top"><h2>{{ __('admin.cat_goes') }}</h2><a class="wh-do" href="{{ $here() }}">{{ __('admin.cat_other') }}</a></div>
                @include('admin-views.catalog._one', ['one' => $loser, 'to' => route('admin.item.catalog.edit', $loser->id)])
                <h2>{{ translate('messages.catalog_what_happens') }}</h2>
                <p class="wg-small">{{ translate('messages.catalog_merge_keeps_content', ['name' => $survivor->called()]) }}</p>
                @forelse ($plan as $step)
                    <div class="ws-row"><p><b><bdi>{{ $step['store'] }}</bdi></b><small>{{ isset($step['move']) ? translate('messages.catalog_merge_step_move', ['id' => $step['move']]) : translate('messages.catalog_merge_step_collide', ['keep' => $step['keep'], 'drop' => $step['drop']]) }}</small></p></div>
                @empty
                    <p class="wg-small">{{ translate('messages.catalog_merge_no_listings') }}</p>
                @endforelse
                @foreach ($blockers as $blocker)<p class="wp-wrong">{{ $blocker }}</p>@endforeach
                <form action="{{ route('admin.item.catalog.merge', $survivor->id) }}" data-send data-ask="{{ translate('messages.catalog_merge_confirm') }}">@csrf<input type="hidden" name="duplicate" value="{{ $loser->id }}"><p class="wp-wrong" role="alert" hidden></p><button class="wp-go" @disabled($blockers)>{{ translate('messages.catalog_merge_now') }}</button></form>
            </section>
        @else
            <form class="wp-search mo-find" role="search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ translate('messages.catalog_search_placeholder') }}" aria-label="{{ translate('messages.catalog_duplicate_to_fold_in') }}"></form>
            @if ($candidates->isEmpty())
                <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.cat_none_alike') }}</p>
            @else
                <ul class="wh-card ap-pick">@foreach ($candidates as $one)<li>@include('admin-views.catalog._one', ['one' => $one, 'to' => $here(['duplicate' => $one->id])])</li>@endforeach</ul>
            @endif
        @endif
    </div>
@endsection
