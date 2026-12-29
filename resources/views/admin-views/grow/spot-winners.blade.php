{{-- Who won each week, and the vouchers customers won with it (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_spots_winners'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_spots_winners') }}</h1><p class="al-about">{{ __('admin.sp_winners_about') }}</p></div></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['weeks', 'open', 'used', 'over'] as $each)<a href="{{ route('admin.grow.spots.winners', array_filter(['show' => $each === 'weeks' ? null : $each, 'q' => $each === 'weeks' ? null : $typed])) }}" @if ($each === $show && ($each !== 'weeks' || $typed === '')) aria-current="page" @endif>{{ __("admin.sp_winners_$each") }}</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search">@if ($show !== 'weeks')<input type="hidden" name="show" value="{{ $show }}">@endif<label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.sp_find_vouchers') }}" aria-label="{{ __('admin.sp_find_vouchers') }}"></label></form></div>
        @isset($vouchers)
            @if ($vouchers->isEmpty())<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.sp_no_vouchers') }}</p>@else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.find_customer') }}</th><th scope="col">{{ __('admin.sp_code') }}</th><th scope="col">{{ __('admin.sp_for') }}</th><th scope="col">{{ __('admin.sp_state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($vouchers as $prize)@include('admin-views.grow._spot_voucher')@endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $vouchers])@endif
        @else
            @if ($weeks->isEmpty())<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.sp_no_winners') }}</p>@endif
            <div class="gr-weeks">@foreach ($weeks as $winner)
                @php
                    $won = $prizes[$winner->id] ?? collect();
                    $used = $won->filter(fn ($prize) => SpotsDesk::voucher($prize) === 'used')->count();
                @endphp
                <section class="wh-card">
                    <div class="wg-top"><div><h2 dir="auto">{{ SpotsDesk::name($winner->place) }}</h2><p>{{ SpotsDesk::week($winner->period) }} · {{ trans_choice('admin.sp_with_votes', $winner->votes_count, ['count' => number_format($winner->votes_count)]) }}@if ($winner->avg_rating > 0) · {{ number_format($winner->avg_rating, 1) }} ★@endif</p></div>@if ($winner->place)<a href="{{ route('admin.grow.spots.place', $winner->place_id) }}">{{ __('admin.sp_place') }}</a>@endif</div>
                    @if ($first = $areas[$winner->period] ?? null)<p class="wg-small">{{ __('admin.sp_area_first') }}: @foreach ($first as $each)@unless ($loop->first) · @endunless<bdi>{{ $each->zone?->localized_display_name ?? '–' }}: {{ SpotsDesk::name($each->place) }}</bdi>@endforeach</p>@endif
                    @if ($won->isEmpty())<p class="wg-small">{{ __('admin.sp_draw_none') }}</p>@else
                    <details class="gr-in"><summary>{{ trans_choice('admin.sp_vouchers_of', $won->count(), ['count' => $won->count()]) }} · {{ __('admin.sp_used') }}: {{ $used }}</summary><table class="wm-table"><tbody>@foreach ($won as $prize)@php $prize->setRelation('place', $winner->place); @endphp @include('admin-views.grow._spot_voucher')@endforeach</tbody></table></details>@endif
                </section>
            @endforeach</div>
            @include('vendor-views.money._pages', ['list' => $weeks])
        @endisset
    </div>
@endsection
