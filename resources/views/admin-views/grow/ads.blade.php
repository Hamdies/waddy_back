{{-- Ads of stores: what waits for Waddy, what runs, what is over (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tone = ['live' => 'paid', 'refused' => 'refused', 'over' => 'quiet', 'paused' => 'quiet'];
    $today = now()->toDateString();
@endphp
@section('title', __('admin.page_ads'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_ads') }}</h1><p class="al-about">{{ __('admin.ads_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="gr-ad" data-fill="{{ json_encode(['again' => '']) }}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('panel.ad_new') }}</button>
        </div>
        <p class="ao-tip pe-gap" data-tone="warm">{{ __('admin.ads_not_shown') }}</p>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_ads') }}">@foreach ($counts as $choice => $count)<a href="{{ route('admin.grow.ads', ['show' => $choice]) }}" @if ($choice === $show) aria-current="page" @endif>{{ __("admin.ads_$choice") }} <b>{{ number_format($count) }}</b></a>@endforeach</nav>
        @if ($ads->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __("admin.ads_none_$show") }}</p>
        @endif
        <ul class="wg-cards">@foreach ($ads as $ad)
            @php
                [$title, $text, $now] = [PromoDesk::words($ad, 'title'), PromoDesk::words($ad, 'description'), PromoDesk::adState($ad)];
                [$name, $from, $until] = [PromoDesk::read($title), substr($ad->start_date, 0, 10), substr($ad->end_date, 0, 10)];
                $fill = ['again' => '', 'kind' => $ad->add_type, 'title_en' => $title['en'], 'title_ar' => $title['ar'], 'text_en' => $text['en'], 'text_ar' => $text['ar'], 'rating' => (bool) $ad->is_rating_active, 'review' => (bool) $ad->is_review_active, 'place' => (string) $ad->priority, 'from' => $from, 'until' => $until];
                $picks = json_encode(['store' => $ad->store ? [['id' => $ad->store_id, 'text' => $ad->store->name]] : []]);
                $pictures = json_encode($ad->add_type === 'store_promotion' ? ['cover_image' => $ad->cover_image_full_url, 'profile_image' => $ad->profile_image_full_url] : (object) []);
                $ended = in_array($now, ['over', 'refused'], true);
                $again = array_diff_key(['again' => (string) $ad->id, 'place' => ''] + $fill, ['from' => 1, 'until' => 1]);
            @endphp
            <li class="wh-card" id="ad-{{ $ad->id }}">
                @if ($ad->add_type === 'video_promotion')<video class="wg-picture" src="{{ $ad->video_attachment_full_url }}" controls preload="none" style="aspect-ratio: 2"></video>
                @else<div class="wg-cover"><img class="wg-picture" src="{{ $ad->cover_image_full_url }}" alt="" loading="lazy" style="aspect-ratio: 2"><img src="{{ $ad->profile_image_full_url }}" alt="" loading="lazy" width="58" height="58"></div>@endif
                <div class="wg-top"><div><h2 dir="auto">{{ $name }}</h2><p>@if ($ad->store && \App\Support\AdminAccess::can('admin.stores.show'))<a href="{{ route('admin.stores.show', $ad->store_id) }}" dir="auto">{{ $ad->store->name }}</a>@else<bdi>{{ $ad->store?->name }}</bdi>@endif</p><p>{{ __('panel.off_dates', ['from' => OfferWords::day($from), 'to' => OfferWords::day($until)]) }}</p></div><span class="wm-state" data-state="{{ $tone[$now] ?? '' }}">{{ __("admin.ad_state_$now") }}</span></div>
                <p class="gr-tags"><span>{{ StoreDesk::kind($ad->module_id) }}</span>@if ($zone = $ad->store?->zone)<span>{{ $zone->display_name ?: $zone->name }}</span>@endif @if ($ad->priority && !$ended)<span>{{ __('admin.ad_place_is', ['place' => $ad->priority]) }}</span>@endif @if ($ad->is_updated && $now === 'waiting')<span>{{ __('admin.ad_changed_by_store') }}</span>@endif</p>
                @if (PromoDesk::read($text))<p class="wg-small" dir="auto">{{ \Illuminate\Support\Str::limit(PromoDesk::read($text), 160) }}</p>@endif
                @if ($why = $now === 'refused' ? $ad->cancellation_note : ($now === 'paused' ? $ad->pause_note : null))<p class="wg-small" dir="auto">{{ __('admin.ad_because', ['why' => $why]) }}</p>@endif
                @if ($now === 'waiting' && $until < $today)<p class="wg-small wp-bad">{{ __('admin.ad_days_over') }}</p>@endif
                <div class="gr-on">@include('vendor-views.grow._switch', ['url' => route('admin.grow.ads.paid', $ad->id), 'on' => $ad->is_paid, 'label' => __('admin.ad_paid_of', ['name' => $name])])<b>{{ __('admin.ad_paid') }}</b></div>
                <div class="wm-row">
                    @if ($now === 'waiting')
                        @if ($until >= $today)<form action="{{ route('admin.grow.ads.decide', $ad->id) }}" data-send>@csrf<input type="hidden" name="status" value="approved"><button class="wp-go">{{ __('admin.app_yes') }}</button></form>@endif
                        <button type="button" class="wp-plain" data-open="gr-refuse" data-fill="{}" data-action="{{ route('admin.grow.ads.decide', $ad->id) }}">{{ __('admin.app_no') }}</button>
                    @elseif ($now === 'paused')<form action="{{ route('admin.grow.ads.decide', $ad->id) }}" data-send>@csrf<input type="hidden" name="status" value="approved"><button class="wp-plain">{{ __('panel.offer_resume') }}</button></form>
                    @elseif (!$ended)<button type="button" class="wp-plain" data-open="gr-pause" data-fill="{}" data-action="{{ route('admin.grow.ads.decide', $ad->id) }}">{{ __('panel.offer_pause') }}</button>@endif
                    @if ($ended)<button type="button" class="wp-plain" data-open="gr-ad" data-fill="{{ json_encode($again) }}" data-picks="{{ $picks }}" data-pictures="{{ $pictures }}">{{ __('panel.ad_again') }}</button>
                    @else<button type="button" class="wp-link" data-open="gr-ad" data-fill="{{ json_encode($fill) }}" data-picks="{{ $picks }}" data-pictures="{{ $pictures }}" data-action="{{ route('admin.grow.ads.save', $ad->id) }}" data-title="{{ __('panel.ad_edit') }}">{{ __('panel.edit') }}</button>@endif
                    <form action="{{ route('admin.grow.ads.drop', $ad->id) }}" data-send data-ask="{{ __('panel.ad_delete_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                </div>
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $ads])
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-ad" aria-labelledby="gr-ad-title">
        <form action="{{ route('admin.grow.ads.add') }}" data-send novalidate>
            @csrf
            <input type="hidden" name="again" value="">
            <header><h2 id="gr-ad-title">{{ __('panel.ad_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'store', 'label' => __('admin.find_store'), 'one' => true])
            <fieldset class="wg-seg"><legend>{{ __('panel.ad_type') }}</legend>
                <label><input type="radio" name="kind" value="store_promotion" checked><span>{{ __('panel.ad_type_store') }}</span></label>
                <label><input type="radio" name="kind" value="video_promotion"><span>{{ __('panel.ad_type_video') }}</span></label>
            </fieldset>
            <div class="wg-pictures" data-for="store_promotion">
                @include('vendor-views.grow._picture', ['name' => 'cover_image', 'label' => __('panel.ad_cover'), 'about' => __('panel.ad_cover_about'), 'ratio' => 2])
                @include('vendor-views.grow._picture', ['name' => 'profile_image', 'label' => __('panel.ad_logo'), 'about' => __('panel.ad_logo_about'), 'ratio' => 1])
            </div>
            <label class="wm-field" data-for="video_promotion"><span>{{ __('panel.ad_video') }} <small>{{ __('panel.ad_video_about') }}</small></span><input type="file" name="video_attachment" accept="video/mp4,video/webm,video/x-matroska,.mkv" data-max="5120" data-wrong="{{ __('panel.ad_wrong_big') }}"></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.ad_title_en') }}</span><input name="title_en" maxlength="191" dir="ltr" lang="en" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.ad_title_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" lang="ar" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_en') }}</span><textarea name="text_en" rows="2" maxlength="1000" dir="ltr" lang="en"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_ar') }}</span><textarea name="text_ar" rows="2" maxlength="1000" dir="rtl" lang="ar"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="from" value="{{ $today }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="until" min="{{ $today }}" value="{{ now()->addDays(13)->toDateString() }}"></label>
            </div>
            <div data-for="store_promotion">
                <label class="wg-check"><input type="checkbox" name="rating" value="1" checked><span>{{ __('panel.ad_rating') }}</span></label>
                <label class="wg-check"><input type="checkbox" name="review" value="1" checked><span>{{ __('panel.ad_reviews') }}</span></label>
            </div>
            @unless ($mine)<label class="wm-field"><span>{{ __('admin.ad_place') }} <small>{{ __('panel.optional') }}</small></span><input name="place" inputmode="numeric" maxlength="3" dir="ltr" autocomplete="off"><small>{{ __('admin.ad_place_about') }}</small></label>@endunless
            <p class="wg-small">{{ __('admin.ad_save_about') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.ad_save') }}</button>
        </form>
    </dialog>
    @foreach (['refuse' => 'denied', 'pause' => 'paused'] as $do => $status)
        <dialog class="wd-dialog wp-dialog wg-dialog gr" id="gr-{{ $do }}" aria-labelledby="gr-{{ $do }}-title">
            <form action="" data-send novalidate>
                @csrf
                <input type="hidden" name="status" value="{{ $status }}">
                <header><h2 id="gr-{{ $do }}-title">{{ __("admin.ad_{$do}_title") }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <label class="wm-field"><span>{{ __('admin.ad_why') }}@if ($do === 'pause') <small>{{ __('panel.optional') }}</small>@endif</span><textarea name="why" rows="3" maxlength="500" dir="auto"></textarea><small>{{ __('admin.ad_why_about') }}</small></label>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __($do === 'pause' ? 'panel.offer_pause' : 'admin.app_no') }}</button>
            </form>
        </dialog>
    @endforeach
@endsection
