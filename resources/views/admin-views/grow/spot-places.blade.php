{{-- The places of Waddy Spots (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $keep = array_filter(['kind' => $with['kind'], 'area' => $with['area'], 'q' => $with['typed']]);
@endphp
@section('title', __('admin.page_spots_places'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><h1>{{ __('admin.page_spots_places') }}</h1><a class="wp-go as-new" href="{{ route('admin.grow.spots.places.new') }}">{{ $icon('plus') }}{{ __('admin.sp_place_new') }}</a></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['all', 'on', 'off'] as $each)<a href="{{ route('admin.grow.spots.places', ($each === 'all' ? [] : ['show' => $each]) + $keep) }}" @if ($each === $with['show']) aria-current="page" @endif>{{ __("admin.sp_show_$each") }}</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search">
            @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.sp_find') }}" aria-label="{{ __('admin.sp_find') }}"></label>
            <select name="kind" aria-label="{{ __('admin.sp_kind') }}"><option value="">{{ __('admin.sp_every_kind') }}</option>@foreach ($kinds as $kind)<option value="{{ $kind->id }}" @selected($kind->id === $with['kind'])>{{ $kind->localized_name }}</option>@endforeach</select>
            <select name="area" aria-label="{{ __('admin.sp_area') }}"><option value="">{{ __('admin.sp_every_area') }}</option>@foreach ($areas as $area)<option value="{{ $area->id }}" @selected($area->id === $with['area'])>{{ $area->localized_display_name }}</option>@endforeach</select>
        </form></div>
        @if ($places->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($keep || $with['show'] !== 'all' ? 'panel.search_empty' : 'admin.sp_no_places') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.sp_place') }}</th><th scope="col">{{ __('admin.sp_kind') }}</th><th scope="col">{{ __('admin.sp_area') }}</th><th scope="col" class="wm-end">{{ __('admin.sp_votes_week') }}</th><th scope="col" class="wm-end">{{ __('admin.sp_rating') }}</th><th></th></tr></thead>
                <tbody>@foreach ($places as $place)
                    @php $name = SpotsDesk::name($place); @endphp
                    <tr>
                        <td><span class="gr-who">@include('admin-views.people._face', ['name' => $name, 'photo' => SpotsDesk::picture('places', $place->raw_image)])<span><a class="wm-a" href="{{ route('admin.grow.spots.place', $place->id) }}"><b dir="auto">{{ $name }}</b></a>@unless ($place->is_active)<small>{{ __('admin.sp_hidden') }}</small>@endunless</span></span></td>
                        <td data-label="{{ __('admin.sp_kind') }}">{{ $place->category?->localized_name ?? '–' }}</td>
                        <td data-label="{{ __('admin.sp_area') }}">{{ $place->zone?->localized_display_name ?? '–' }}</td>
                        <td class="wm-end" data-label="{{ __('admin.sp_votes_week') }}"><b>{{ number_format($place->votes_count) }}</b></td>
                        <td class="wm-end" data-label="{{ __('admin.sp_rating') }}">{{ $place->votes_avg_rating ? number_format($place->votes_avg_rating, 1) . ' ★' : '–' }}</td>
                        <td><div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.spots.place.turn', $place->id), 'on' => $place->is_active, 'label' => __('admin.sp_place_switch', ['name' => $name])])<a class="wp-link" href="{{ route('admin.grow.spots.place', $place->id) }}">{{ __('panel.edit') }}</a></div></td>
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $places])
        @endif
    </div>
@endsection
