{{-- People outside every zone who asked for Waddy: where to open next (AD-8). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\ZoneDesk;
    use App\Support\AppClock;
    use App\Support\VendorDesign;
    $day = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y') : '';
    $near = fn ($zone) => $zone ? ZoneDesk::name($zone) : __('admin.zn_nowhere');
    $source = fn ($key) => trans()->has("admin.zn_from_$key") ? __("admin.zn_from_$key") : ($key ?: __('admin.zn_from_app'));
@endphp
@section('title', __('admin.zn_requests'))
@include('admin-views.zones._files', ['areas' => []])
@section('content')
    <div class="mo as pe gr st zn">
        <a class="wp-link gr-back" href="{{ route('admin.zones.index') }}">{{ __('admin.page_zones') }}</a>
        <div class="ao-head"><div><h1>{{ __('admin.zn_requests') }}</h1><p class="al-about">{{ __('admin.zn_requests_about') }}</p></div></div>
        @if ($zones->isEmpty())<section class="wh-card"><p class="ch-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('admin.zn_requests_none') }}</p></section>
        @else
            <section class="wh-card"><h2>{{ __('admin.zn_req_near') }}</h2><ul class="gr-prizes">@foreach ($zones as $row)
                <li><div><b dir="auto">{{ $near($row->zone) }}</b><small>{{ __('admin.zn_req_said', ['reachable' => $row->reachable, 'guests' => $row->guests, 'day' => $day($row->latest)]) }}</small></div><b>{{ trans_choice('admin.zn_people', $row->total, ['count' => number_format($row->total)]) }}</b></li>@endforeach</ul>{{ $zones->links() }}</section>
            <div class="st-columns">
                <section class="wh-card"><h2>{{ __('admin.zn_req_source') }}</h2><ul class="gr-prizes">@foreach ($sources as $row)<li><div><b>{{ $source($row->source) }}</b></div><b>{{ number_format($row->total) }}</b></li>@endforeach</ul></section>
                @if ($stores->isNotEmpty())<section class="wh-card"><h2>{{ __('admin.zn_req_stores') }}</h2><ul class="gr-prizes">@foreach ($stores as $row)<li><div><b dir="auto">{{ $row->store?->name ?? __('admin.zn_req_gone') }}</b></div><b>{{ number_format($row->total) }}</b></li>@endforeach</ul></section>@endif
            </div>
            <section class="wh-card"><h2>{{ __('admin.zn_req_latest') }}</h2><ul class="gr-prizes">@foreach ($recent as $row)<li><div><b dir="auto">{{ $row->address ?: $near($row->zone) }}</b><small>{{ $source($row->source) }}@if ($row->notified) · {{ __('admin.zn_req_told') }}@endif</small></div><small>{{ $day($row->created_at) }}</small></li>@endforeach</ul></section>
        @endif
    </div>
@endsection
