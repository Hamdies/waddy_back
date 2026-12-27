@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
@endphp

@section('title', __('panel.' . $entry['key']))

@if ($year)
    @push('head')
        <link rel="stylesheet" href="{{ VendorDesign::asset('home.css') }}">
    @endpush
@endif

@section('content')
    <h1>{{ __('panel.' . $entry['key']) }}</h1>
    <p class="wd-lead">{{ __('panel.' . $entry['key'] . '_about') }}</p>
    <ul class="wd-list">
        @foreach ($entry['pages'] as $page)
            <li><a href="{{ $page['url'] }}"><b>{{ __('panel.' . $page['key']) }}</b><span>{{ __('panel.' . $page['key'] . '_about') }}</span></a></li>
        @endforeach
    </ul>
    @if ($year)
        @php
            $top = max(1, ...array_column($year, 'earned'), ...array_column($year, 'commission'));
        @endphp
        <section class="wh-card wh-year wh-first">
            <div class="wh-row">
                <h2>{{ __('panel.this_year') }}</h2>
                <div class="wh-legend">
                    <span><i></i>{{ __('panel.earned') }} <b>{{ StoreOrderBoard::money(array_sum(array_column($year, 'earned'))) }}</b></span>
                    <span><i></i>{{ __('panel.commission') }} <b>{{ StoreOrderBoard::money(array_sum(array_column($year, 'commission'))) }}</b></span>
                </div>
            </div>
            <ul class="wh-bars">
                @foreach ($year as $month)
                    <li title="{{ $words = __('panel.by_month_one', ['month' => $month['month'], 'earned' => StoreOrderBoard::money($month['earned']), 'commission' => StoreOrderBoard::money($month['commission'])]) }}">
                        <span class="wh-said">{{ $words }}</span>
                        <span class="wh-pair" aria-hidden="true"><i style="height:{{ round(max(0, 100 * $month['earned'] / $top), 1) }}%"></i><i style="height:{{ round(max(0, 100 * $month['commission'] / $top), 1) }}%"></i></span>
                        <small aria-hidden="true">{{ $month['short'] }}</small>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
