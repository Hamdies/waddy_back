{{-- Waddy's own riders (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\RiderDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::money(...);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'zone' => $with['zone'], 'vehicle' => $with['vehicle'], 'q' => $with['typed'], 'sort' => $sort === 'new' ? null : $sort]);
@endphp
@section('title', __('admin.tab_riders'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ __('admin.tab_riders') }}</h1><a class="wp-go as-new" href="{{ route('admin.people.riders.new') }}">{{ $icon('plus') }}{{ __('admin.page_rider_add') }}</a></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.riders_which') }}">
            @foreach ($counts as $show => $count)
                @continue(!$count && $show !== 'all' && $show !== $with['show'])
                <a href="{{ route('admin.people.riders', array_filter(['show' => $show === 'all' ? null : $show] + $asked)) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.riders_$show") }} <b>{{ number_format($count) }}</b></a>
            @endforeach
        </nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.riders_find') }}" aria-label="{{ __('admin.riders_find') }}"></label>
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                @if ($vehicles->count() > 1)<select name="vehicle" aria-label="{{ __('admin.rd_vehicle') }}"><option value="">{{ __('admin.riders_every_vehicle') }}</option>@foreach ($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected($with['vehicle'] === $vehicle->id)>{{ $vehicle->type }}</option>@endforeach</select>@endif
                <select name="sort" aria-label="{{ __('admin.sort') }}">@foreach (RiderDesk::SORTS as $each)<option value="{{ $each === 'new' ? '' : $each }}" @selected($sort === $each)>{{ __("admin.riders_sort_$each") }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.people.riders.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.search_empty' : 'admin.riders_none') }}</p>
        @else
            <div class="wh-table ao-table as-table pe-table pe-riders"><table>
                <thead><tr><th scope="col">{{ __('admin.find_rider') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_zone') }}</th><th scope="col" class="wh-wide">{{ __('admin.rd_now') }}</th><th scope="col" class="wh-wide">{{ __('admin.rd_month') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_rating') }}</th><th scope="col" class="wh-wide">{{ __('admin.rd_cash') }}</th><th scope="col">{{ __('admin.col_state') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr><td><a href="{{ route('admin.people.rider', $row['id']) }}">@include('admin-views.people._face', $row)<span><b dir="auto">{{ $row['name'] }}</b><small><bdi dir="ltr">{{ $row['phone'] }}</bdi></small>
                            @if ($row['now'] || $row['cash'] > 0)<small class="ao-narrow">@if ($row['now']){{ trans_choice('admin.rd_carries', $row['now'], ['count' => $row['now']]) }}@endif @if ($row['now'] && $row['cash'] > 0) · @endif @if ($row['cash'] > 0)<span @class(['ao-red' => $row['over']])>{{ __('admin.rd_holds', ['amount' => $cash($row['cash'])]) }}</span>@endif</small>@endif</span></a></td>
                        <td class="wh-wide">{{ $row['zone'] ?? '–' }}@if ($row['vehicle'])<small class="pe-sub">{{ $row['vehicle'] }}</small>@endif</td>
                        <td class="wh-wide">@if ($row['now'])<b>{{ $row['now'] }}</b>@else–@endif</td>
                        <td class="wh-wide">{{ number_format($row['month']) }}</td>
                        <td class="wh-wide">@if ($row['rating'])<b>{{ $row['rating'][0] }}</b> <span class="pe-many">({{ number_format($row['rating'][1]) }})</span>@else–@endif</td>
                        <td class="wh-wide">@if ($row['cash'] > 0)<span @class(['ao-red' => $row['over']])>{{ $cash($row['cash']) }}</span>@else–@endif</td>
                        <td>@include('admin-views.people._rider_state', ['state' => $row['state']])</td></tr>
                @endforeach</tbody></table></div>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
@endsection
