{{-- Challenges: do this and get XP (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\XpDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_xp_challenges'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_xp_challenges') }}</h1><p class="al-about">{{ __('admin.xp_challenges_about') }}</p></div>
            @if ($may)<button type="button" class="wp-go as-new" data-open="gr-challenge" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.xp_challenge_new') }}</button>@endif
        </div>
        @if (!$on)<div class="ao-tip pe-gap">{{ $icon('warn') }}<p><b>{{ __('admin.xp_is_off') }}</b><span>{{ __('admin.xp_is_off_about') }}</span></p></div>
        @elseif ($missing && $challenges->isNotEmpty())<p class="ao-tip pe-gap">{{ __(count($missing) > 1 ? 'admin.xp_none_on' : 'admin.xp_no_' . reset($missing)) }}</p>@endif
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.xp_zone_only') }}</p>@endunless
        @if ($challenges->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.xp_challenges_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.word_name') }}</th><th scope="col">{{ __('admin.xp_to_do') }}</th><th scope="col">{{ __('admin.xp_often') }}</th><th scope="col" class="wm-end">{{ __('admin.xp_gets') }}</th><th scope="col" class="wm-end">{{ __('admin.xp_finished') }}</th><th></th></tr></thead>
                <tbody>@foreach ($challenges as $challenge)
                    @php
                        [$names, $texts] = [PromoDesk::words($challenge, 'title'), PromoDesk::words($challenge, 'description')];
                        // Our own line is not theirs to change: it follows what there is to do.
                        foreach ($texts as $language => $line) {
                            $texts[$language] = $line === XpDesk::line($challenge, $language) ? '' : $line;
                        }
                        $name = PromoDesk::read($names);
                        $with = $challenge->conditions ?? [];
                        $store = $stores[$with['store_id'] ?? 0] ?? null;
                        $works = in_array($challenge->challenge_type, XpDesk::CHALLENGES, true);
                        $fill = ['title_en' => $names['en'], 'title_ar' => $names['ar'], 'text_en' => $texts['en'], 'text_ar' => $texts['ar'], 'kind' => $works ? $challenge->challenge_type : 'complete_order', 'amount' => (string) ($with['min_amount'] ?? ''), 'orders' => (string) ($with['order_count'] ?? ''), 'often' => $challenge->frequency, 'points' => (string) $challenge->xp_reward, 'hours' => (string) $challenge->time_limit_hours];
                    @endphp
                    <tr>
                        <td><b dir="auto">{{ $name }}</b></td>
                        <td data-label="{{ __('admin.xp_to_do') }}"><span><span @class(['wp-bad' => !$works])>{{ XpDesk::asks($challenge) }}</span>@if ($store)<small>{{ __('admin.xp_from_store', ['name' => $store->name]) }}</small>@endif</span></td>
                        <td data-label="{{ __('admin.xp_often') }}"><span>{{ __("admin.xp_often_$challenge->frequency") }}<small>{{ __('admin.xp_within', ['time' => XpDesk::time($challenge->time_limit_hours)]) }}</small></span></td>
                        <td class="wm-end" data-label="{{ __('admin.xp_gets') }}"><b>{{ __('admin.xp_many', ['count' => number_format($challenge->xp_reward)]) }}</b></td>
                        <td class="wm-end" data-label="{{ __('admin.xp_finished') }}">{{ $challenge->taken ? __('panel.coupon_used_of', ['count' => number_format($challenge->finished), 'total' => number_format($challenge->taken)]) : '–' }}</td>
                        <td>@if ($may)<div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.xp.challenges.turn', $challenge->id), 'on' => $challenge->status, 'label' => __('admin.camp_switch', ['name' => $name])])
                            <button type="button" class="wp-link" data-open="gr-challenge" data-fill="{{ json_encode($fill) }}" data-picks="{{ json_encode(['store' => $store ? [['id' => $store->id, 'text' => $store->name]] : []]) }}" data-action="{{ route('admin.grow.xp.challenges.save', $challenge->id) }}" data-title="{{ __('admin.xp_challenge_edit') }}">{{ __('panel.edit') }}</button>
                            <form action="{{ route('admin.grow.xp.challenges.drop', $challenge->id) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></div>@endif</td>
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $challenges])
        @endif
    </div>

    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-challenge" aria-labelledby="gr-challenge-title">
        <form action="{{ route('admin.grow.xp.challenges.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-challenge-title">{{ __('admin.xp_challenge_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg gr-four"><legend>{{ __('admin.xp_to_do') }}</legend>@foreach (XpDesk::CHALLENGES as $kind)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($loop->first)><span>{{ __("admin.xp_do_$kind") }}</span></label>@endforeach</fieldset>
            <label class="wm-field" data-for="min_order_amount"><span>{{ __('admin.xp_amount') }}</span><input name="amount" inputmode="numeric" maxlength="6" dir="ltr" autocomplete="off"><small>{{ __('admin.xp_amount_about') }}</small></label>
            <label class="wm-field" data-for="multiple_orders"><span>{{ __('admin.xp_orders') }}</span><input name="orders" inputmode="numeric" maxlength="2" dir="ltr" autocomplete="off"></label>
            <p class="wg-small" data-for="new_store">{{ __('admin.xp_new_store_about') }}</p>
            <div data-for="complete_order min_order_amount multiple_orders">@include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'store', 'label' => __('admin.xp_store'), 'one' => true, 'about' => __('admin.xp_store_about')])</div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.xp_often') }}</span><select name="often">@foreach (['daily', 'weekly'] as $often)<option value="{{ $often }}">{{ __("admin.xp_often_$often") }}</option>@endforeach</select></label>
                <label class="wm-field"><span>{{ __('admin.xp_reward') }}</span><input name="points" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.xp_time') }} <small>{{ __('panel.optional') }}</small></span><input name="hours" inputmode="numeric" maxlength="3" dir="ltr" autocomplete="off"><small>{{ __('admin.xp_time_about') }}</small></label>
            </div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="100" dir="ltr" lang="en" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="100" dir="rtl" lang="ar" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_en') }} <small>{{ __('panel.optional') }}</small></span><textarea name="text_en" rows="2" maxlength="300" dir="ltr" lang="en"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_ar') }} <small>{{ __('panel.optional') }}</small></span><textarea name="text_ar" rows="2" maxlength="300" dir="rtl" lang="ar"></textarea></label>
            </div>
            <p class="wg-small">{{ __('admin.xp_text_about') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    @endif
@endsection
