{{-- What customers look for and no store near them sells (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\MissedSearches;
    use App\Services\AdminPanel\Scope;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $toStores = AdminAccess::can('admin.stores.index');
    $toCatalogue = AdminAccess::can('admin.item.catalog.index');
@endphp
@section('title', __('admin.page_searches'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_searches') }}</h1><p class="al-about">{{ __('admin.ms_about', ['days' => MissedSearches::DAYS, 'people' => MissedSearches::PEOPLE]) }}</p></div></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">
            <a href="{{ route('admin.grow.searches') }}" @if ($show === 'missing') aria-current="page" @endif>{{ __('admin.ms_missing') }}</a>
            <a href="{{ route('admin.grow.searches', ['show' => 'hidden']) }}" @if ($show === 'hidden') aria-current="page" @endif>{{ __('admin.ms_hidden') }}@if ($hidden) <b>{{ count($hidden) }}</b>@endif</a>
        </nav>
        @if ($show === 'hidden')
            @if (!$hidden)<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.ms_none_hidden') }}</p>@else
            <section class="wh-card wm-list"><ul class="gr-prizes gr-flat">@foreach ($hidden as $words)<li><div><b dir="auto">{{ $words }}</b></div><form action="{{ route('admin.grow.searches.turn') }}" data-send>@csrf<input type="hidden" name="words" value="{{ $words }}"><input type="hidden" name="hide" value="0"><button class="wp-link">{{ __('admin.ms_back') }}</button></form></li>@endforeach</ul></section>@endif
        @elseif (!$rows)
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.ms_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.ms_words') }}</th><th scope="col" class="wm-end">{{ __('admin.ms_people') }}</th><th scope="col">{{ __('admin.ms_where') }}</th><th scope="col">{{ __('admin.ms_last') }}</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $row)<tr>
                    <td><b class="gr-words" dir="auto">{{ $row['words'] }}</b></td>
                    <td class="wm-end" data-label="{{ __('admin.ms_people') }}"><b>{{ number_format($row['people']) }}</b></td>
                    <td data-label="{{ __('admin.ms_where') }}"><span>{{ $row['zone'] ?: '–' }}<small>@if ($toStores)<a class="wm-a" href="{{ route('admin.stores.index', array_filter(['show' => 'all', 'kind' => Scope::code($row['module']), 'zone' => count($row['zones']) === 1 ? $row['zones'][0] : null])) }}">@endif{{ StoreDesk::kind($row['module']) }} · {{ trans_choice('admin.ms_stores', $row['stores'], ['count' => number_format($row['stores'])]) }}@if ($toStores)</a>@endif</small></span></td>
                    <td data-label="{{ __('admin.ms_last') }}">{{ StoreOrderBoard::day($row['last']) }}</td>
                    <td><div class="wg-acts">@if ($toCatalogue && Scope::code($row['module']) !== 'food')<a class="wp-link" href="{{ route('admin.item.catalog.index', ['module_id' => $row['module'], 'q' => $row['words']]) }}">{{ __('admin.ms_catalogue') }}</a>@endif
                        <form action="{{ route('admin.grow.searches.turn') }}" data-send>@csrf<input type="hidden" name="words" value="{{ $row['words'] }}"><input type="hidden" name="hide" value="1"><button class="wp-link" aria-label="{{ __('admin.ms_hide_words', ['words' => $row['words']]) }}">{{ __('admin.ms_hide') }}</button></form></div></td>
                </tr>@endforeach</tbody>
            </table></section>
            <p class="wg-small gr-foot">{{ __('admin.ms_foot') }}</p>
        @endif
    </div>
@endsection
