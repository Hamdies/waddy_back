{{-- Where Waddy delivers, and what it costs there (AD-8). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\FeeRises;
    use App\Services\AdminPanel\ZoneDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $comma = app()->getLocale() === 'ar' ? '، ' : ', ';
@endphp
@section('title', __('admin.page_zones'))
@include('admin-views.zones._files')
@section('content')
    <div class="mo as pe gr st zn">
        <div class="ao-head"><div><h1>{{ __('admin.page_zones') }}</h1><p class="al-about">{{ __('admin.zn_about') }}</p></div>
            <div class="wg-acts"><a class="wb-plain" href="{{ route('admin.zones.file') }}">{{ $icon('doc') }}{{ __('admin.zn_file') }}</a><a class="wp-go st-new" href="{{ route('admin.zones.create') }}">{{ $icon('plus') }}{{ __('admin.zn_add') }}</a></div></div>
        @if ($zones->isEmpty())<section class="wh-card"><p class="ch-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('admin.zn_none') }}</p></section>
        @else<div class="zn-map" id="zn-all" aria-label="{{ __('admin.zn_map') }}"></div>@endif
        <ul class="st-ways zn-list">@foreach ($zones as $zone)
            @php
                $name = ZoneDesk::name($zone);
                $paid = $zone->modules->reject(fn ($kind) => in_array($kind->module_type, ZoneDesk::NO_FEES, true));
                $ways = array_filter(ZoneDesk::PAYMENTS, fn ($way) => $zone->$way && $open[$way]);
            @endphp
            <li class="wh-card" id="zone-{{ $zone->id }}" @if (!$zone->status) data-off @endif>
                <div class="wg-top"><h2 dir="auto"><a href="{{ route('admin.zones.show', $zone->id) }}">{{ $name }}</a></h2><span class="wm-state" data-state="{{ $zone->status ? 'paid' : 'quiet' }}">{{ __($zone->status ? 'admin.zn_is_open' : 'admin.zn_is_closed') }}</span></div>
                @foreach ($rises[$zone->id] as $rise)<p class="zn-now">{{ $icon('clock') }}<span><b>{{ __('admin.zn_rise_is', ['price' => FeeRises::price($rise)]) }}</b><small><bdi>{{ FeeRises::name($rise) }}</bdi> · {{ FeeRises::when($rise) }}</small></span></p>@endforeach
                <dl class="zn-many">@foreach (['stores', 'riders', 'orders'] as $what)<div><dt>{{ __("admin.zn_$what") }}</dt><dd>{{ number_format($counts[$what][$zone->id] ?? 0) }}</dd></div>@endforeach</dl>
                <ul class="zn-fees">@forelse ($paid as $kind)<li><b><bdi>{{ $kind->module_name }}</bdi></b><span>{{ ZoneDesk::fee($kind->pivot) }}</span></li>@empty<li class="wp-bad">{{ __('admin.zn_no_kinds') }}</li>@endforelse</ul>
                <p class="wg-small">{{ __('admin.zn_pay') }}: <b>{{ $ways ? implode($comma, array_map(fn ($way) => __("admin.zn_$way"), $ways)) : __('admin.zn_no_pay') }}</b></p>
                <div class="wg-acts"><a class="wp-link" href="{{ route('admin.zones.show', $zone->id) }}" aria-label="{{ __('admin.word_edit', ['name' => $name]) }}">{{ __('panel.edit') }}</a>
                    @if ($paid->isNotEmpty())<button type="button" class="wp-link" data-rise="{{ json_encode(['url' => route('admin.zones.rise', $zone->id), 'zone' => $name, 'has' => $paid->pluck('id')->values(), 'fill' => ['when' => 'now']]) }}" aria-label="{{ __('admin.zn_raise_in', ['name' => $name]) }}">{{ __('admin.zn_raise') }}</button>@endif
                    <form action="{{ route('admin.zones.turn', $zone->id) }}" data-send data-ask="{{ __($zone->status ? 'admin.zn_close_ask' : 'admin.zn_open_ask', ['name' => $name]) }}">@csrf<input type="hidden" name="status" value="{{ $zone->status ? 0 : 1 }}"><button @class(['wp-link', 'wp-bad' => $zone->status]) aria-label="{{ __($zone->status ? 'admin.zn_close_in' : 'admin.zn_open_in', ['name' => $name]) }}">{{ __($zone->status ? 'admin.zn_close' : 'admin.zn_open') }}</button></form></div>
            </li>
        @endforeach</ul>
    </div>
    @include('admin-views.zones._rise', ['kinds' => $zones->flatMap->modules->unique('id')->reject(fn ($kind) => in_array($kind->module_type, ZoneDesk::NO_FEES, true))->sortBy('id')])
@endsection
