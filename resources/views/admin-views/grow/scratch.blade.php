{{-- Printed scratch cards: one row for each box (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $part = fn (int $some, int $all) => $all ? round($some * 100 / $all) . '%' : '–';
@endphp
@section('title', __('admin.page_scratch'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_scratch') }}</h1><p class="al-about">{{ __('admin.scr_about') }}</p></div>
            @if ($may)<div class="gr-heads"><button type="button" class="wb-plain" data-open="gr-scr-rules" data-fill="{}">{{ __('admin.scr_rules') }}</button>@if ($on)<button type="button" class="wp-go as-new" data-open="gr-box" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.scr_new') }}</button>@endif</div>@endif
        </div>
        @unless ($on)<div class="ao-tip pe-gap">{{ $icon('warn') }}<p><b>{{ __('admin.scr_is_off') }}</b><span>{{ __('admin.scr_is_off_about') }}</span></p></div>@endunless
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.scr_zone_only') }}</p>@endunless
        @if ($boxes->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.scr_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.scr_box') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_cards') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_winners') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_typed') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_used') }}</th><th scope="col">{{ __('admin.scr_until') }}</th><th></th></tr></thead>
                <tbody>@foreach ($boxes as $box)<tr>
                    <td><a class="gr-name" href="{{ route('admin.grow.scratch.show', $box->id) }}"><b dir="auto">{{ $box->name }}</b></a><small>{{ $box->zone ? ($box->zone->display_name ?: $box->zone->name) : __('admin.scr_every_zone') }}</small></td>
                    <td class="wm-end" data-label="{{ __('admin.scr_cards') }}">{{ number_format($box->quantity) }}</td>
                    <td class="wm-end" data-label="{{ __('admin.scr_winners') }}"><span>{{ number_format($box->winners) }}<small>{{ $part($box->winners, $box->quantity) }}</small></span></td>
                    <td class="wm-end" data-label="{{ __('admin.scr_typed') }}"><span>{{ number_format($box->typed) }}<small>{{ $part($box->typed, $box->winners) }}</small></span></td>
                    <td class="wm-end" data-label="{{ __('admin.scr_used') }}">{{ number_format($box->used) }}</td>
                    <td data-label="{{ __('admin.scr_until') }}"><span>{{ OfferWords::day($box->use_before->toDateString()) }}@if ($box->isExpired())<small>{{ __('panel.offer_state_over') }}</small>@endif</span></td>
                    <td><div class="wg-acts">@if ($may && !$box->isExpired())@include('vendor-views.grow._switch', ['url' => route('admin.grow.scratch.turn', $box->id), 'on' => $box->active, 'label' => __('admin.camp_switch', ['name' => $box->name])])@endif<a class="wp-link" href="{{ route('admin.grow.scratch.show', $box->id) }}">{{ __('admin.scr_open') }}</a></div></td>
                </tr>@endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $boxes])
        @endif
    </div>

    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-scr-rules" aria-labelledby="gr-scr-rules-title">
        <form action="{{ route('admin.grow.scratch.rules') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-scr-rules-title">{{ __('admin.scr_rules') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="ws-row"><p><b>{{ __('admin.scr_rule_on') }}</b><small>{{ __('admin.scr_is_off_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="on" value="1" @checked($on)><i></i></span></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.scr_cap') }}</span><input name="cap" value="{{ $cap }}" inputmode="numeric" maxlength="3" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.scr_cap_days') }}</span><input name="days" value="{{ $days }}" inputmode="numeric" maxlength="3" dir="ltr" autocomplete="off"></label>
            </div>
            <p class="wg-small">{{ __('admin.scr_cap_about') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    @if ($on)<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-box" aria-labelledby="gr-box-title">
        <form action="{{ route('admin.grow.scratch.add') }}" data-send data-mix="{{ __('admin.scr_mix') }}" data-most="{{ __('admin.scr_mix_cost') }}" data-over="{{ __('admin.scr_wrong_more') }}" novalidate>
            @csrf
            <header><h2 id="gr-box-title">{{ __('admin.scr_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.scr_name') }}</span><input name="name" maxlength="50" autocomplete="off" dir="ltr" placeholder="W1"><small>{{ __('admin.scr_name_about') }}</small></label>
                <label class="wm-field"><span>{{ __('admin.scr_cards') }}</span><input name="quantity" value="500" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.scr_free') }}</span><input name="free" value="300" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.scr_less') }}</span><input name="less" value="0" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
            </div>
            <div class="wg-pair" data-less hidden>
                <label class="wm-field"><span>{{ __('admin.xp_value') }}</span><input name="value" inputmode="decimal" maxlength="7" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.offer_min') }}</span><input name="least" inputmode="decimal" maxlength="8" dir="ltr" autocomplete="off" placeholder="0"></label>
            </div>
            <p class="wg-seen" role="status"><b data-mix-said></b><small data-mix-cost hidden></small></p>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.scr_until') }}</span><input type="date" name="use_before" min="{{ now()->toDateString() }}" value="{{ now()->addMonths(3)->toDateString() }}"><small>{{ __('admin.scr_until_about') }}</small></label>
                <label class="wm-field"><span>{{ __('admin.col_zone') }}</span><select name="zone"><option value="">{{ __('admin.scr_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}">{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select></label>
            </div>
            <p class="wg-small">{{ __('admin.scr_next') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.scr_make') }}</button>
        </form>
    </dialog>@endif
    @endif
@endsection
