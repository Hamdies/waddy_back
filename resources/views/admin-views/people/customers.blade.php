{{-- Every customer (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\CustomerDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::money(...);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'kind' => $with['kind'], 'zone' => $with['zone'], 'q' => $with['typed'], 'sort' => $sort === 'new' ? null : $sort]);
@endphp
@section('title', __('admin.tab_customers'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ __('admin.tab_customers') }}</h1></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.cust_which') }}">
            @foreach ($counts as $show => $count)
                @continue(!$count && $show !== 'all' && $show !== $with['show'])
                <a href="{{ route('admin.people.customers', array_filter(['show' => $show === 'all' ? null : $show] + $asked)) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.cust_$show", ['days' => CustomerDesk::QUIET]) }} <b>{{ number_format($count) }}</b></a>
            @endforeach
        </nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.cust_find') }}" aria-label="{{ __('admin.cust_find') }}"></label>
                <select name="kind" aria-label="{{ __('admin.cust_from') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach (['food', 'grocery', 'pets'] as $kind)<option value="{{ $kind }}" @selected($with['kind'] === $kind)>{{ __('admin.cust_ordered', ['kind' => __("admin.kind_$kind")]) }}</option>@endforeach</select>
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                <select name="sort" aria-label="{{ __('admin.sort') }}">@foreach (CustomerDesk::SORTS as $each)<option value="{{ $each === 'new' ? '' : $each }}" @selected($sort === $each)>{{ __("admin.cust_sort_$each") }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.people.customers.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.search_empty' : 'admin.cust_none') }}</p>
        @else
            <div class="wh-table ao-table as-table pe-table"><table>
                <thead><tr><th scope="col">{{ __('admin.find_customer') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_zone') }}</th><th scope="col" class="wh-wide">{{ __('admin.cust_orders') }}</th><th scope="col" class="wh-wide">{{ __('admin.cust_last') }}</th><th scope="col" class="wh-wide">{{ __('admin.cust_spent') }}</th><th scope="col">{{ __('admin.cust_has') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr><td><a href="{{ route('admin.people.customer', $row['id']) }}">@include('admin-views.people._face', $row)<span><b dir="auto">{{ $row['name'] }}</b><small><bdi dir="ltr">{{ $row['phone'] ?: $row['email'] }}</bdi><span class="ao-narrow"> · {{ trans_choice('admin.cust_many', $row['orders'], ['count' => number_format($row['orders'])]) }}</span></small>
                            @unless ($row['on'])<small class="ao-red">{{ __('admin.cust_off') }}</small>@endunless</span></a></td>
                        <td class="wh-wide">{{ $row['zone'] ?? '–' }}</td>
                        <td class="wh-wide"><b>{{ number_format($row['orders']) }}</b></td>
                        <td class="wh-wide">{{ $row['last'] ? StoreOrderBoard::day($row['last']) : '–' }}</td>
                        <td class="wh-wide">{{ $row['spent'] > 0 ? $cash($row['spent']) : '–' }}</td>
                        <td>{{ $row['wallet'] > 0 ? $cash($row['wallet']) : '–' }}</td></tr>
                @endforeach</tbody></table></div>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
@endsection
