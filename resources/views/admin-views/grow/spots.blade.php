{{-- Waddy Spots this week: who leads, until when, what waits, and the last draw (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $most = max(1, (int) $board->max('votes'));
    $last = $ends->copy()->subMinute()->locale(app()->getLocale()); // midnight belongs to the next day
    $left = (int) ceil(max(0, now()->diffInMinutes($ends, false)) / 60);
@endphp
@section('title', __('admin.sp_title'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.sp_title') }}</h1><p class="al-about">{{ __('admin.sp_ends', ['week' => SpotsDesk::week($period), 'day' => $last->translatedFormat('l'), 'time' => $last->translatedFormat('g:i a')]) }} · {{ $left >= 48 ? trans_choice('admin.sp_days_left', intdiv($left, 24), ['count' => intdiv($left, 24)]) : trans_choice('admin.sp_hours_left', $left, ['count' => $left]) }}</p></div></div>
        @unless ($rules['open'])<div class="ao-tip pe-gap">{{ $icon('warn') }}<p><b>{{ __('admin.sp_closed_now') }}</b><span>{{ __('admin.sp_closed_about') }}</span></p><a class="wb-plain" href="{{ route('admin.grow.spots.rules') }}">{{ __('admin.page_spots_rules') }}</a></div>@endunless
        @if ($unclosed && $rules['open'])<div class="ao-tip pe-gap">{{ $icon('warn') }}<p><b>{{ __('admin.sp_unclosed') }}</b><span>{{ __('admin.sp_unclosed_about') }}</span></p><form action="{{ route('admin.grow.spots.close') }}" data-send data-ask="{{ __('admin.sp_close_ask') }}">@csrf<button class="wb-plain">{{ __('admin.sp_close') }}</button></form></div>@endif
        <div class="wm-tiles gr-even">
            <section class="wh-card"><h2>{{ __('admin.sp_votes') }}</h2><strong>{{ number_format($votes) }}</strong><a class="wp-link" href="{{ route('admin.grow.spots.votes') }}">{{ __('admin.sp_see') }}</a></section>
            <section class="wh-card"><h2>{{ __('admin.sp_raced') }}</h2><strong>{{ number_format($raced) }}</strong><small>{{ trans_choice('admin.sp_of_places', $places, ['count' => number_format($places)]) }}</small></section>
            <section class="wh-card"><h2>{{ __('admin.sp_reported') }}</h2><strong>{{ number_format($waiting['reviews']) }}</strong>@if ($waiting['reviews'])<a class="wp-link" href="{{ route('admin.grow.spots.reviews', ['show' => 'reported']) }}">{{ __('admin.need_check') }}</a>@else<small>{{ __('admin.sp_none_waiting') }}</small>@endif</section>
            <section class="wh-card"><h2>{{ __('admin.sp_ideas_new') }}</h2><strong>{{ number_format($waiting['ideas']) }}</strong>@if ($waiting['ideas'])<a class="wp-link" href="{{ route('admin.grow.spots.ideas') }}">{{ __('admin.need_check') }}</a>@else<small>{{ __('admin.sp_none_waiting') }}</small>@endif</section>
        </div>
        <div class="as-two gr-race">
            <section class="wh-card">
                <div class="wg-top"><div><h2>{{ __('admin.sp_board') }}</h2><p>{{ __('admin.sp_board_about') }}</p></div></div>
                @if ($board->isEmpty())<p class="wm-none">{{ __('admin.sp_board_none') }}</p>@else
                <ol class="gr-board">@foreach ($board as $row)<li>
                    <b class="gr-rank" @if ($row->rank === 1) data-first @endif>{{ $row->rank }}</b>
                    <div><a class="wm-a" href="{{ route('admin.grow.spots.place', $row->place->id) }}"><b dir="auto">{{ SpotsDesk::name($row->place) }}</b></a><small>{{ implode(' · ', array_filter([$row->place->category?->localized_name, $row->place->zone?->localized_display_name, $row->before ? ($row->before === $row->rank ? __('admin.sp_same_rank') : __('admin.sp_was_rank', ['rank' => $row->before])) : __('admin.sp_new_rank')])) }}</small>
                        <span class="gr-line" aria-hidden="true"><i style="inline-size: {{ round($row->votes * 100 / $most) }}%"></i></span></div>
                    <p><b>{{ number_format($row->votes) }}</b><small>{{ $row->tied ? __('admin.sp_tied') : trans_choice('admin.sp_votes_word', $row->votes) }}</small></p>
                </li>@endforeach</ol>@endif
            </section>
            <div class="as-side">
                @if ($draw)
                    <section class="wh-card wh-today gr-champ"><h2>{{ __('admin.sp_last', ['week' => SpotsDesk::week($draw['winner']->period)]) }}</h2><strong dir="auto">{{ SpotsDesk::name($draw['winner']->place) }}</strong><p>{{ trans_choice('admin.sp_with_votes', $draw['winner']->votes_count, ['count' => number_format($draw['winner']->votes_count)]) }}</p>
                        <dl><div><dt>{{ __('admin.sp_in_draw') }}</dt><dd>{{ number_format($draw['pool']) }}</dd></div><div><dt>{{ __('admin.sp_won') }}</dt><dd>{{ number_format($draw['vouchers']->count()) }}</dd></div><div><dt>{{ __('admin.sp_used') }}</dt><dd>{{ number_format($draw['vouchers']->filter(fn ($prize) => SpotsDesk::voucher($prize) === 'used')->count()) }}</dd></div></dl></section>
                    <section class="wh-card"><div class="wg-top"><h2>{{ __('admin.sp_draw_winners') }}</h2><a href="{{ route('admin.grow.spots.winners') }}">{{ __('admin.sp_all_winners') }}</a></div>
                        @if ($draw['vouchers']->isEmpty())<p class="wm-none">{{ __('admin.sp_draw_none') }}</p>@else<ul class="gr-prizes">@foreach ($draw['vouchers'] as $prize)<li><div>@include('admin-views.grow._spot_who', ['user' => $prize->user, 'small' => $prize->code])</div><small>{{ __('admin.sp_voucher_' . SpotsDesk::voucher($prize)) }}</small></li>@endforeach</ul>@endif</section>
                @endif
                <section class="wh-card"><h2>{{ __('admin.sp_how') }}</h2><p class="wg-small">{{ $rules['prizeEnabled'] ? trans_choice('admin.sp_how_draw', (int) $rules['winnersPerWeek'], ['count' => (int) $rules['winnersPerWeek'], 'amount' => \App\Services\StoreOrderBoard::money((float) $rules['valueCap'])]) : __('admin.sp_how_no_draw') }}</p><a class="wp-link" href="{{ route('admin.grow.spots.rules') }}">{{ __('admin.page_spots_rules') }}</a></section>
            </div>
        </div>
    </div>
@endsection
