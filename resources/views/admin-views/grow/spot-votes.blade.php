{{-- Votes of one week, and everybody who votes (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    use Modules\PlacesToVisit\Services\RaceClock;
    $icon = VendorDesign::icon(...);
    $running = ($week ?? null) === RaceClock::period();
    $keep = $show === 'people' ? [] : array_filter(['week' => $running ? null : $week, 'place' => $place?->id]);
@endphp
@section('title', __('admin.page_spots_votes'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_spots_votes') }}</h1><p class="al-about">{{ __($show === 'people' ? 'admin.sp_people_about' : 'admin.sp_votes_about') }}</p></div></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['all', 'out', 'people'] as $each)<a href="{{ route('admin.grow.spots.votes', ($each === 'all' ? [] : ['show' => $each]) + ($each === 'people' ? [] : $keep)) }}" @if ($each === $show) aria-current="page" @endif>{{ __($each === "all" ? "admin.sp_votes_all_chip" : "admin.sp_votes_$each") }}</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search">
            @if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
            @if ($place ?? null)<input type="hidden" name="place" value="{{ $place->id }}">@endif
            <label class="wp-search">{{ $icon('search') }}@php $hint = __($show === 'people' ? 'admin.cust_find' : 'admin.sp_find_votes'); @endphp<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ $hint }}" aria-label="{{ $hint }}"></label>
            @if ($show !== 'people')<select name="week" aria-label="{{ __('admin.sp_week') }}">@foreach ($weeks as $each)<option value="{{ $each }}" @selected($each === $week)>{{ $each === RaceClock::period() ? __('admin.sp_this_week') : SpotsDesk::week($each) }}</option>@endforeach</select>@endif
        </form></div>
        @if ($place ?? null)<p class="gr-tags gr-only"><span>{{ __('admin.sp_only', ['name' => SpotsDesk::name($place)]) }}</span><a class="wp-link" href="{{ route('admin.grow.spots.votes', $running ? [] : ['week' => $week]) }}">{{ __('admin.sp_every_place') }}</a></p>@endif
        @if ($show === 'people')
            @if ($people->isEmpty())<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.sp_no_votes') }}</p>@else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.find_customer') }}</th><th scope="col" class="wm-end">{{ __('admin.sp_weeks_voted') }}</th><th scope="col">{{ __('admin.sp_last_vote') }}</th><th scope="col" class="wm-end">{{ __('admin.sp_won') }}</th></tr></thead>
                <tbody>@foreach ($people as $user)<tr>
                    <td>@include('admin-views.grow._spot_who', ['user' => $user])</td>
                    <td class="wm-end" data-label="{{ __('admin.sp_weeks_voted') }}"><b>{{ number_format($user->weeks) }}</b></td>
                    <td data-label="{{ __('admin.sp_last_vote') }}">{{ SpotsDesk::week($user->last_week) }}</td>
                    <td class="wm-end" data-label="{{ __('admin.sp_won') }}">{{ $user->won ?: '–' }}</td>
                </tr>@endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $people])@endif
        @elseif ($votes->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' || $place ? 'panel.search_empty' : ($show === 'out' ? 'admin.sp_no_votes_out' : 'admin.sp_no_votes')) }}</p>
        @else
            @unless ($running)<p class="ao-tip pe-gap">{{ __('admin.sp_vote_closed') }}</p>@endunless
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.find_customer') }}</th><th scope="col">{{ __('admin.sp_place') }}</th><th scope="col">{{ __('admin.sp_when') }}</th><th scope="col" class="wm-end">{{ __('admin.sp_counts') }}</th></tr></thead>
                <tbody>@foreach ($votes as $vote)<tr>
                    <td>@include('admin-views.grow._spot_who', ['user' => $vote->user])</td>
                    <td data-label="{{ __('admin.sp_place') }}"><span><a class="wm-a" href="{{ route('admin.grow.spots.place', $vote->place_id) }}"><bdi>{{ SpotsDesk::name($vote->place) }}</bdi></a>@if ($vote->place?->zone)<small>{{ $vote->place->zone->localized_display_name }}</small>@endif</span></td>
                    <td data-label="{{ __('admin.sp_when') }}">{{ $vote->created_at ? StoreOrderBoard::day($vote->created_at) : '–' }}</td>
                    <td class="wm-end" data-label="{{ __('admin.sp_counts') }}">@if ($running)@include('vendor-views.grow._switch', ['url' => route('admin.grow.spots.votes.count', $vote->id), 'on' => !$vote->is_flagged, 'label' => __('admin.sp_vote_switch', ['name' => $vote->user ? \App\Services\AdminPanel\OrderBoard::name($vote->user) : '#' . $vote->id])])@else{{ __($vote->is_flagged ? 'admin.sp_no' : 'admin.sp_yes') }}@endif</td>
                </tr>@endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $votes])
        @endif
    </div>
@endsection
