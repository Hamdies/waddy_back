{{-- Campaigns: a picture at the top of the app that opens a list of stores (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet', 'confirmed' => 'paid', 'rejected' => 'refused'];
    $hour = fn ($time) => $time ? substr($time, 0, 5) : null;
    $when = fn ($one) => $one->start_date && $one->end_date ? OfferWords::when($one->start_date->toDateString(), $one->end_date->toDateString(), $hour($one->start_time), $hour($one->end_time)) : __('panel.campaign_always');
    $state = fn ($one) => PromoDesk::state((bool) $one->status, $one->start_date?->toDateString(), $one->end_date?->toDateString());
@endphp
@section('title', __('admin.page_campaigns_stores'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_campaigns_stores') }}</h1><p class="al-about">{{ __('admin.camp_about') }}</p></div>
            @if ($may)<button type="button" class="wp-go as-new" data-open="gr-campaign" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.camp_new') }}</button>@endif
        </div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_campaigns_stores') }}">
            @foreach ($counts as $show => $count)<a href="{{ route('admin.grow.campaigns', $show === 'ended' ? ['show' => 'ended'] : []) }}" @if (($show === 'ended') === $ended) aria-current="page" @endif>{{ __("admin.coupons_$show") }} <b>{{ number_format($count) }}</b></a>@endforeach
        </nav>
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.camp_zone_only') }}</p>@endunless
        @if ($campaigns->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($ended ? 'admin.camp_none_ended' : 'admin.camp_none') }}</p>
        @endif
        <ul class="wg-cards wg-wide">@foreach ($campaigns as $campaign)
            @php
                [$title, $text, $now] = [PromoDesk::words($campaign, 'title'), PromoDesk::words($campaign, 'description'), $state($campaign)];
                $text = array_map(fn ($words) => trim(html_entity_decode(strip_tags($words))), $text);
                $name = PromoDesk::read($title);
                $by = $campaign->stores->countBy(fn ($store) => $store->pivot->campaign_status);
                $fill = ['title_en' => $title['en'], 'title_ar' => $title['ar'], 'text_en' => $text['en'], 'text_ar' => $text['ar'], 'module' => (string) $campaign->module_id, 'start_date' => $campaign->start_date?->toDateString() ?? now()->toDateString(), 'end_date' => $campaign->end_date?->toDateString() ?? now()->addMonth()->toDateString()] + ($campaign->start_time ? ['start_time' => $hour($campaign->start_time), 'end_time' => $hour($campaign->end_time) ?? '23:59'] : []);
            @endphp
            <li class="wh-card" id="campaign-{{ $campaign->id }}">
                <img class="wg-picture" src="{{ $campaign->image_full_url }}" alt="" loading="lazy">
                <div class="wg-top"><div><h2 dir="auto">{{ $name }}</h2><p>{{ $when($campaign) }}</p></div>
                    @if ($may)@include('vendor-views.grow._switch', ['url' => route('admin.grow.campaigns.turn', $campaign->id), 'on' => $campaign->status, 'label' => __('admin.camp_switch', ['name' => $name])])@endif</div>
                <p class="gr-tags"><span class="wm-state" data-state="{{ $tone[$now] ?? '' }}">{{ __("panel.offer_state_$now") }}</span><span>{{ StoreDesk::kind($campaign->module_id) }}</span></p>
                @if (PromoDesk::read($text))<p class="wg-small" dir="auto">{{ \Illuminate\Support\Str::limit(PromoDesk::read($text), 180) }}</p>@endif
                @if ($may && $now === 'live' && !$by->get('confirmed') && $campaign->stores->isNotEmpty())<p class="wg-small wp-bad">{{ __('admin.camp_empty') }}</p>@endif
                @if ($campaign->stores->isEmpty())<p class="wg-small @if ($may && $now === 'live') wp-bad @endif">{{ $may ? __('admin.camp_empty') : trans_choice('admin.camp_stores', 0, ['count' => 0]) }}</p>
                @else<details class="gr-in" @if ($by->get('pending') && !$ended) open @endif>
                    <summary>{{ trans_choice('admin.camp_stores', $by->get('confirmed', 0), ['count' => $by->get('confirmed', 0)]) }}@if ($by->get('pending')) <b>{{ trans_choice('admin.camp_asking', $by->get('pending'), ['count' => $by->get('pending')]) }}</b>@endif</summary>
                    <ul>@foreach ($campaign->stores as $store)
                        @php($is = $store->pivot->campaign_status)
                        <li><div><b dir="auto">{{ $store->name }}</b><small>{{ $store->zone?->display_name ?: $store->zone?->name }}@if ($is === 'rejected') · {{ __('panel.ad_state_denied') }}@elseif ($is === 'pending') · {{ __('admin.camp_asks') }}@endif</small></div>
                            <div class="wg-acts">
                                @if ($is !== 'confirmed')<form action="{{ route('admin.grow.campaigns.answer', [$campaign->id, $store->id]) }}" data-send>@csrf<input type="hidden" name="say" value="confirmed"><button class="wp-plain" aria-label="{{ __('admin.camp_accept_of', ['name' => $store->name]) }}">{{ __('admin.app_yes') }}</button></form>@endif
                                @if ($is === 'pending')<form action="{{ route('admin.grow.campaigns.answer', [$campaign->id, $store->id]) }}" data-send data-ask="{{ __('admin.camp_refuse_ask', ['name' => $store->name]) }}">@csrf<input type="hidden" name="say" value="rejected"><button class="wp-link wp-bad" aria-label="{{ __('admin.camp_refuse_of', ['name' => $store->name]) }}">{{ __('admin.app_no') }}</button></form>
                                @else<form action="{{ route('admin.grow.campaigns.answer', [$campaign->id, $store->id]) }}" data-send data-ask="{{ __('admin.camp_out_ask', ['name' => $store->name]) }}">@csrf<input type="hidden" name="say" value="out"><button class="wp-link wp-bad" aria-label="{{ __('admin.camp_out_of', ['name' => $store->name]) }}">{{ __('admin.camp_out') }}</button></form>@endif
                            </div></li>
                    @endforeach</ul>
                </details>@endif
                <div class="wm-row">
                    @unless ($ended)<button type="button" class="wp-plain" data-open="gr-join" data-fill="{}" data-action="{{ route('admin.grow.campaigns.join', $campaign->id) }}" data-title="{{ __('admin.camp_join_title', ['name' => $name]) }}">{{ __('admin.camp_join') }}</button>@endunless
                    @if ($may)<button type="button" class="wp-link" data-open="gr-campaign" data-fill="{{ json_encode($fill) }}" data-pictures="{{ json_encode(['image' => $campaign->image_full_url]) }}" data-action="{{ route('admin.grow.campaigns.save', $campaign->id) }}" data-title="{{ __('admin.camp_edit') }}">{{ __('panel.edit') }}</button>
                    <form action="{{ route('admin.grow.campaigns.drop', $campaign->id) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>@endif
                </div>
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $campaigns])

        @if ($products->isNotEmpty())
            <section class="wh-card wm-list pe-gap">
                <h2>{{ __('admin.camp_products') }}</h2><p class="wg-small">{{ __('admin.camp_products_about') }}</p>
                <table class="wm-table">
                    <thead><tr><th scope="col">{{ __('panel.col_product') }}</th><th scope="col">{{ __('panel.campaign_when') }}</th><th scope="col" class="wm-end">{{ __('panel.campaign_price') }}</th><th></th></tr></thead>
                    <tbody>@foreach ($products as $product)<tr>
                        <td><b dir="auto">{{ $product->title }}</b><small>{{ $product->store?->name }}</small></td><td data-label="{{ __('panel.campaign_when') }}">{{ $when($product) }}</td><td class="wm-end" data-label="{{ __('panel.campaign_price') }}">{{ \App\Services\StoreOrderBoard::exact((float) $product->price) }}</td>
                        <td><div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.campaigns.product.turn', $product->id), 'on' => $product->status, 'label' => __('admin.camp_switch', ['name' => $product->title])])<form action="{{ route('admin.grow.campaigns.product.drop', $product->id) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $product->title]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></div></td>
                    </tr>@endforeach</tbody>
                </table>
            </section>
        @endif
    </div>

    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-campaign" aria-labelledby="gr-campaign-title">
        <form action="{{ route('admin.grow.campaigns.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-campaign-title">{{ __('admin.camp_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.banner_picture'), 'about' => __('admin.banner_shape'), 'ratio' => 3])
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="191" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_en') }}</span><textarea name="text_en" rows="2" maxlength="1000" dir="ltr" lang="en"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_ar') }}</span><textarea name="text_ar" rows="2" maxlength="1000" dir="rtl" lang="ar"></textarea></label>
            </div>
            <label class="wm-field"><span>{{ __('admin.col_kind') }}</span><select name="module">@foreach ($kinds as $kind)<option value="{{ $kind->id }}">{{ StoreDesk::kind($kind->id) }}</option>@endforeach</select></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" value="{{ now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="end_date" value="{{ now()->addDays(13)->toDateString() }}"></label>
            </div>
            <label class="wg-check"><input type="checkbox" name="hours" value="1" data-shows="gr-hours"><span>{{ __('panel.offer_hours') }}</span></label>
            <div class="wg-pair" id="gr-hours" hidden>
                <label class="wm-field"><span>{{ __('panel.offer_hours_from') }}</span><input type="time" name="start_time" value="15:00"></label>
                <label class="wm-field"><span>{{ __('panel.offer_hours_to') }}</span><input type="time" name="end_time" value="18:00"></label>
            </div>
            <p class="wg-small">{{ __('admin.camp_next') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.camp_save') }}</button>
        </form>
    </dialog>
    @endif
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-join" aria-labelledby="gr-join-title">
        <form action="" data-send novalidate>
            @csrf
            <header><h2 id="gr-join-title">{{ __('admin.camp_join') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'stores[]', 'label' => __('admin.offer_stores'), 'about' => __('admin.camp_join_about')])
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.camp_join') }}</button>
        </form>
    </dialog>
@endsection
