{{-- Every store that joined (AD-5): what is wrong with one is said in its row. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreDocumentService;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminMenu;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'kind' => $with['kind'], 'zone' => $with['zone'], 'q' => $with['typed'], 'sort' => $sort === 'orders' ? null : $sort]);
    $here = fn (array $more) => route('admin.stores.index', array_filter($more + $asked));
    $tone = ['on' => '', 'paused' => 'soon', 'off' => 'late'];
@endphp
@section('title', __('admin.tab_stores'))
@include('admin-views.stores._files')
@section('content')
    <div class="mo as">
        <div class="ao-head">
            <h1>{{ __('admin.tab_stores') }}</h1>
            <a class="wp-go as-new" href="{{ route('admin.stores.new') }}">{{ $icon('plus') }}{{ __('admin.page_store_add') }}</a>
        </div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.stores_which') }}">
            @foreach ($counts as $show => $count)
                @continue(!$count && $show !== 'all' && $show !== $with['show'])
                <a href="{{ $here(['show' => $show === 'all' ? null : $show, 'page' => null]) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.stores_$show") }} <b>{{ $count }}</b></a>
            @endforeach
        </nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.stores_find') }}" aria-label="{{ __('admin.stores_find') }}"></label>
                <select name="kind" aria-label="{{ __('admin.col_kind') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach (['food', 'grocery', 'pets'] as $kind)<option value="{{ $kind }}" @selected($with['kind'] === $kind)>{{ __("admin.kind_$kind") }}</option>@endforeach</select>
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                <select name="sort" aria-label="{{ __('admin.sort') }}">@foreach (StoreDesk::SORTS as $each)<option value="{{ $each === 'orders' ? '' : $each }}" @selected($sort === $each)>{{ __("admin.sort_$each") }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.stores.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.search_empty' : 'admin.stores_none') }}</p>
        @else
            <div class="wh-table ao-table as-table"><table>
                <thead><tr><th scope="col">{{ __('admin.find_store') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_zone') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_month') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_rating') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_commission') }}</th><th scope="col">{{ __('admin.col_state') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr><td><a href="{{ route('admin.stores.show', $row['id']) }}">@include('admin-views.stores._logo', $row)<span><b dir="auto">{{ $row['name'] }}</b><small>{{ $row['kind'] }}<span class="ao-narrow"> · {{ $row['zone'] }} · {{ __('admin.col_month') }}: {{ number_format($row['month']) }}</span></small>
                            @if ($row['angry'] >= StoreDesk::COMPLAINTS)<small class="ao-red">{{ trans_choice('admin.tip_store_angry', $row['angry'], ['count' => $row['angry']]) }}</small>@endif
                            @if ($row['ending'])<small class="ao-warm">{{ __($row['ending']['day']->isPast() ? 'admin.tip_paper_over' : 'admin.tip_paper_ends', ['name' => StoreDocumentService::label($row['ending']['type'], $row['ending']['store']->module?->module_type)[app()->getLocale() === 'ar' ? 1 : 0], 'date' => StoreDesk::day($row['ending']['day'])]) }}</small>@endif</span></a></td>
                        <td class="wh-wide">{{ $row['zone'] ?? '–' }}</td>
                        <td class="wh-wide"><b>{{ number_format($row['month']) }}</b></td>
                        <td class="wh-wide">@if ($row['rating'])<b>{{ $row['rating'][0] }}</b> <small class="as-count">({{ $row['rating'][1] }})</small>@else–@endif</td>
                        <td class="wh-wide">{{ $row['plan'] ? __('admin.deal_plan') : ($row['commission'] === null ? __('admin.deal_usual') : \App\Http\Controllers\Admin\StoreDeskController::percent($row['commission'])) }}</td>
                        <td><span class="wb-time" data-tone="{{ $tone[$row['state']] }}">{{ __("admin.store_is_$row[state]") }}</span></td></tr>
                @endforeach</tbody></table></div>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
@endsection
