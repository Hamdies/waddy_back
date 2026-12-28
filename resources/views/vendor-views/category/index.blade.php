{{-- Waddy's categories for this kind of store, and how many products the store has in each (RD-7). --}}
@extends('layouts.vendor.next')

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
@endphp

@section('title', __('panel.categories'))

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush

@section('content')
    <div class="wp-head"><h1>{{ __('panel.categories') }}</h1>
        <a class="wp-plain" href="{{ route('vendor.category.export-categories', ['type' => 'excel']) }}">{{ $icon('doc') }}{{ __('panel.categories_file') }}</a>
        <a class="wp-plain" href="{{ route('vendor.category.export-sub-categories', ['type' => 'excel']) }}">{{ $icon('doc') }}{{ __('panel.categories_subs_file') }}</a>
    </div>
    <p class="wp-about">{{ __('panel.categories_about') }}</p>
    <form class="wp-search wm-search ws-find" role="search">{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.categories_find') }}" aria-label="{{ __('panel.categories_find') }}"></form>
    @if ($categories->isEmpty())<section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.approval_none_found') }}</p></section>@endif
    @foreach ([1 => 'add_yours', 0 => 'add_others'] as $used => $label)
        @if (($group = $categories->where('used', (bool) $used))->isNotEmpty())
            <section class="wg-ideas"><h2>{{ __("panel.$label") }}</h2>
                <ul class="wg-cards">
                    @foreach ($group as $one)
                        <li class="wh-card">
                            <div class="wg-top"><div><h2>{{ $one['name'] }}</h2><p class="wg-small">{{ __('panel.categories_number', ['id' => $one['id']]) }}@if ($one['tax']) · {{ $one['tax'] }}@endif</p></div>@if ($one['count'])<span class="wm-state" data-state="paid">{{ trans_choice('panel.categories_products', $one['count'], ['count' => number_format($one['count'])]) }}</span>@endif</div>
                            @if ($one['subs'])
                                <details class="wg-more" @if ($search !== '') open @endif><summary>{{ trans_choice('panel.categories_subs', count($one['subs']), ['count' => count($one['subs'])]) }}</summary>
                                    <dl class="wm-sum wm-small">@foreach ($one['subs'] as $sub)<div><dt>{{ $sub['name'] }} <small>{{ __('panel.categories_number', ['id' => $sub['id']]) }}</small></dt><dd>{{ $sub['count'] ? number_format($sub['count']) : '' }}</dd></div>@endforeach</dl>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
@endsection
