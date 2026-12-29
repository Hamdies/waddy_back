{{-- One box of scratch cards: who got which cards, and how many came back (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\ScratchCardService;
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $part = fn (int $some, int $all) => $all ? round($some * 100 / $all) . '%' : '–';
    $mix = $box->outcome_mix;
    $ended = $box->isExpired();
    $state = $ended ? 'over' : ($box->active ? 'live' : 'paused');
    $zone = fn ($zone) => $zone ? ($zone->display_name ?: $zone->name) : null;
    $next = min($box->quantity, 1 + (int) collect($rows)->max(fn ($row) => $row['range']->to_no));
    $gives = array_filter([
        ($mix['free_delivery'] ?? 0) ? __('admin.scr_free') . ': ' . number_format($mix['free_delivery']) : null,
        ($mix['discount'] ?? 0) ? __('admin.scr_less') . ': ' . number_format($mix['discount']) . ' (' . implode(' · ', array_filter([__('admin.xp_gives_discount', ['amount' => StoreOrderBoard::exact((float) $mix['discount_value'])]), ($mix['discount_min_order'] ?? 0) > 0 ? __('admin.xp_gives_over', ['amount' => StoreOrderBoard::exact((float) $mix['discount_min_order'])]) : null])) . ')' : null,
    ]);
@endphp
@section('title', __('admin.scr_title', ['name' => $box->name]))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <a class="wp-link gr-back" href="{{ route('admin.grow.scratch') }}">{{ __('admin.page_scratch') }}</a>
        <div class="ao-head">
            <div><h1 dir="auto">{{ __('admin.scr_title', ['name' => $box->name]) }}</h1><p class="al-about">{{ implode(' · ', $gives) }}</p>
                <p class="gr-tags"><span class="wm-state" data-state="{{ $state === 'live' ? 'paid' : 'quiet' }}">{{ __("panel.offer_state_$state") }}</span><span>{{ $zone($box->zone) ?? __('admin.scr_every_zone') }}</span><span>{{ __('panel.coupon_until', ['date' => OfferWords::day($box->use_before->toDateString())]) }}</span></p></div>
            @if ($may)<div class="gr-heads"><a class="wb-plain" href="{{ route('admin.grow.scratch.file', $box->id) }}">{{ $icon('doc') }}{{ __('admin.scr_file') }}</a>
                <button type="button" class="wb-plain" data-open="gr-day" data-fill="{}">{{ __('admin.scr_extend') }}</button>
                @unless ($ended)<span class="gr-on"><b>{{ __('admin.scr_works') }}</b>@include('vendor-views.grow._switch', ['url' => route('admin.grow.scratch.turn', $box->id), 'on' => $box->active, 'label' => __('admin.camp_switch', ['name' => $box->name])])</span>@endunless</div>@endif
        </div>
        @if (!$box->active && !$ended)<p class="ao-tip pe-gap">{{ __('admin.scr_not_yet') }}</p>@endif
        <div class="wm-tiles">
            @foreach ([['scr_cards', $box->quantity, null], ['scr_winners', $box->winners, $part($box->winners, $box->quantity)], ['scr_typed', $box->typed, $part($box->typed, $box->winners)], ['scr_used', $box->used, $part($box->used, $box->winners)]] as [$word, $many, $of])
                <section class="wh-card"><h2>{{ __("admin.$word") }}</h2><strong>{{ number_format($many) }}</strong><small>{{ $of ? __($word === 'scr_winners' ? 'admin.scr_of_cards' : 'admin.scr_of_winners', ['part' => $of]) : __('admin.scr_cards_about') }}</small></section>
            @endforeach
        </div>
        <section class="wh-card wm-list">
            <div class="wg-top"><div><h2>{{ __('admin.scr_hands') }}</h2><p>{{ __('admin.scr_hands_about') }}</p></div>@if ($may)<button type="button" class="wp-plain" data-open="gr-hand" data-fill="{}">{{ __('admin.scr_hand_new') }}</button>@endif</div>
            @if (!$rows)<p class="wm-none">{{ __('admin.scr_hands_none') }}</p>@else
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.scr_who') }}</th><th scope="col">{{ __('admin.scr_cards') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_winners') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_typed') }}</th><th scope="col" class="wm-end">{{ __('admin.scr_used') }}</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $row)@php $hand = $row['range']; @endphp<tr>
                    <td><b dir="auto">{{ $hand->holder_name }}</b><small>{{ implode(' · ', array_filter([__("admin.scr_$hand->holder_type"), $zone($hand->zone)])) }}</small>@if ($hand->notes)<small dir="auto">{{ $hand->notes }}</small>@endif
                        @foreach ($row['flags'] as $flag)<small class="wp-bad">{{ __("admin.scr_flag_$flag") }}</small>@endforeach</td>
                    <td data-label="{{ __('admin.scr_cards') }}"><span><bdi dir="ltr" style="white-space:nowrap">{{ $hand->from_no }}–{{ $hand->to_no }}</bdi><small>{{ OfferWords::day($hand->handed_at->toDateString()) }}</small></span></td>
                    <td class="wm-end" data-label="{{ __('admin.scr_winners') }}">{{ number_format($row['winners']) }}</td>
                    <td class="wm-end" data-label="{{ __('admin.scr_typed') }}"><span>{{ number_format($row['reached']) }} · {{ $part($row['reached'], $row['winners']) }}<small>{{ __('admin.scr_zone_rate', ['part' => round($row['zone_rate'] * 100) . '%']) }}</small></span></td>
                    <td class="wm-end" data-label="{{ __('admin.scr_used') }}">{{ number_format($row['used']) }}</td>
                    <td>@if ($may)<div class="wg-acts"><form action="{{ route('admin.grow.scratch.hand.drop', [$box->id, $hand->id]) }}" data-send data-ask="{{ __('admin.scr_hand_ask', ['name' => $hand->holder_name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></div>@endif</td>
                </tr>@endforeach</tbody>
            </table>
            <p class="wg-small">{{ __('admin.scr_judge', ['count' => ScratchCardService::REPORT_MIN_HOLDER_WINNERS]) }}</p>@endif
        </section>
    </div>

    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-day" aria-labelledby="gr-day-title">
        <form action="{{ route('admin.grow.scratch.day', $box->id) }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-day-title">{{ __('admin.scr_extend') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('admin.scr_until') }}</span><input type="date" name="use_before" min="{{ $box->use_before->copy()->addDay()->toDateString() }}" value="{{ $box->use_before->copy()->addMonth()->toDateString() }}"><small>{{ __('admin.scr_extend_about') }}</small></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-hand" aria-labelledby="gr-hand-title">
        <form action="{{ route('admin.grow.scratch.hand', $box->id) }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-hand-title">{{ __('admin.scr_hand_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg"><legend>{{ __('admin.scr_who') }}</legend>@foreach (['rider', 'store'] as $who)<label><input type="radio" name="holder_type" value="{{ $who }}" @checked($loop->first)><span>{{ __("admin.scr_$who") }}</span></label>@endforeach</fieldset>
            <label class="wm-field"><span>{{ __('admin.word_name') }}</span><input name="holder_name" maxlength="100" dir="auto" autocomplete="off" list="gr-holders"><datalist id="gr-holders">@foreach ($names as $name)<option value="{{ $name }}"></option>@endforeach</datalist><small>{{ __('admin.scr_who_about') }}</small></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.scr_from_card') }}</span><input name="from_no" value="{{ $next }}" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.scr_to_card') }}</span><input name="to_no" value="{{ min($box->quantity, $next + 49) }}" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.scr_handed_at') }}</span><input type="date" name="handed_at" value="{{ now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('admin.col_zone') }}</span><select name="zone"><option value="">{{ $zone($box->zone) ?? '–' }}</option>@foreach ($zones as $each)@continue($each->id === $box->zone_id)<option value="{{ $each->id }}">{{ $zone($each) }}</option>@endforeach</select></label>
            </div>
            <label class="wm-field"><span>{{ __('admin.scr_note') }} <small>{{ __('panel.optional') }}</small></span><input name="notes" maxlength="255" dir="auto" autocomplete="off"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    @endif
@endsection
