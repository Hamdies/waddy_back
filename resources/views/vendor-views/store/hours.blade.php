{{-- Opening hours as a week, and days off (RD-6). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreHours;
    use App\Support\StoreWords;
    $icon = fn ($name) => \App\Support\VendorDesign::icon($name);
    $kind = fn ($ranges) => $ranges === [] ? 'closed' : ($ranges === [StoreHours::ALL_DAY] ? 'all' : 'hours');
@endphp

@section('title', __('panel.hours'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.hours') }}</h1></div>
    @if (!array_filter($week))
        <p class="wp-note"><span>{{ __('panel.hours_none') }}</span></p>
    @endif

    <section class="wh-card ws-card">
        <ul class="ws-week">
            @foreach (StoreHours::WEEK as $day)
                @php($name = StoreWords::day($day))
                <li @if ($day === $today) data-today @endif>
                    <b>{{ $name }} @if ($day === $today)<small>{{ __('panel.hours_today') }}</small>@endif</b>
                    <span @if (!$week[$day]) class="ws-closed" @endif>
                        @forelse ($week[$day] as $range)<span>{{ StoreWords::hours($range) }}</span>@empty{{ __('panel.hours_closed') }}@endforelse
                    </span>
                    <button type="button" class="wh-do" data-open="ws-day" data-fill="{{ json_encode(['day' => $day, 'kind' => $kind($week[$day])]) }}" data-title="{{ $name }}" data-ranges="{{ json_encode($kind($week[$day]) === 'hours' ? $week[$day] : []) }}" aria-label="{{ __('panel.hours_edit', ['day' => $name]) }}">{{ __('panel.edit') }}</button>
                </li>
            @endforeach
        </ul>
    </section>

    @include('vendor-views.store._holidays')

    <dialog class="wd-dialog wp-dialog wg-dialog" id="ws-day" aria-labelledby="ws-day-title" data-most="{{ StoreHours::MAX_RANGES }}">
        <form action="{{ route('vendor.business-settings.hours.save') }}" data-send novalidate>
            @csrf
            <input type="hidden" name="day" value="0">
            <header><h2 id="ws-day-title">{{ __('panel.hours') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg ws-seg">
                <legend>{{ __('panel.hours_kind') }}</legend>
                @foreach (['hours', 'all', 'closed'] as $choice)
                    <label><input type="radio" name="kind" value="{{ $choice }}" @checked($choice === 'hours')><span>{{ __("panel.hours_kind_$choice") }}</span></label>
                @endforeach
            </fieldset>
            <div data-for="hours" class="ws-ranges">
                <div data-rows></div>
                <template>
                    <div class="ws-range">
                        <label class="wm-field"><span>{{ __('panel.hours_opens') }}</span><input type="time" name="from[]"></label>
                        <label class="wm-field"><span>{{ __('panel.hours_closes') }}</span><input type="time" name="to[]"></label>
                        <button type="button" class="wp-x" data-less aria-label="{{ __('panel.hours_remove') }}">{{ $icon('close') }}</button>
                        <small hidden>{{ __('panel.hours_next') }}</small>
                    </div>
                </template>
                <button type="button" class="wp-link" data-range>{{ __('panel.hours_add') }}</button>
            </div>
            <fieldset class="ws-copy">
                <legend>{{ __('panel.hours_copy') }}</legend>
                <button type="button" data-all>{{ __('panel.hours_copy_all') }}</button>
                @foreach (StoreHours::WEEK as $day)
                    <label><input type="checkbox" name="copy[]" value="{{ $day }}"><span>{{ StoreWords::day($day) }}</span></label>
                @endforeach
            </fieldset>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
