{{-- The store's ads in the app, which Waddy checks first (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $state = fn ($ad) => match (true) {
        $ad->status === 'pending' => 'pending',
        $ad->status === 'denied' => 'denied',
        $ad->status === 'expired' || $ad->active === 0 => 'ended',
        $ad->status === 'paused' => 'paused',
        default => $ad->active === 2 ? 'soon' : 'running',
    };
    $tone = ['running' => 'paid', 'denied' => 'refused', 'ended' => 'quiet', 'paused' => 'quiet'];
    $word = fn ($ad, $key, $language) => (string) $ad->translations->where('key', $key)->firstWhere('locale', $language)?->value;
    $shown = fn ($ad, $key) => $word($ad, $key, app()->getLocale()) ?: (string) $ad->getRawOriginal($key);
    $fill = fn ($ad, bool $dates) => json_encode(['advertisement_type' => $ad->add_type, 'title[1]' => $word($ad, 'title', 'en') ?: ($word($ad, 'title', 'ar') ? '' : (string) $ad->getRawOriginal('title')), 'title[2]' => $word($ad, 'title', 'ar'),
        'description[1]' => $word($ad, 'description', 'en') ?: ($word($ad, 'description', 'ar') ? '' : (string) $ad->getRawOriginal('description')), 'description[2]' => $word($ad, 'description', 'ar'),
        'rating' => (bool) $ad->is_rating_active, 'review' => (bool) $ad->is_review_active]
        + ($dates && substr($ad->start_date, 0, 10) >= date('Y-m-d') ? ['from' => substr($ad->start_date, 0, 10), 'until' => substr($ad->end_date, 0, 10)] : ($dates && substr($ad->end_date, 0, 10) >= date('Y-m-d') ? ['until' => substr($ad->end_date, 0, 10)] : [])));
    $pictures = fn ($ad) => json_encode($ad->add_type === 'store_promotion' ? ['cover_image' => $ad->cover_image_full_url, 'profile_image' => $ad->profile_image_full_url] : (object) []);
@endphp

@section('title', __('panel.ads'))

@include('vendor-views.grow._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.ads') }}</h1>
        @if ($canAdd)<button type="button" class="wp-go" data-open="wg-ad" data-fill="{}" @if (request('add')) data-press @endif>{{ $icon('plus') }}{{ __('panel.ad_new') }}</button>@endif
    </div>
    <p class="wp-about">{{ __('panel.ads_lead') }}</p>
    <div class="wm-dates"><nav class="wm-chips" aria-label="{{ __('panel.ads') }}">
        @foreach ($count as $choice => $many)<a href="{{ route('vendor.advertisement.index', $choice === 'all' ? [] : ['show' => $choice]) }}" @if ($choice === $show) aria-current="true" @endif>{{ __("panel.ads_$choice") }} <b>{{ $many }}</b></a>@endforeach
    </nav></div>

    @if ($ads->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.ad_none') }}</p></section>
    @endif
    <ul class="wg-cards">
        @foreach ($ads as $ad)
            @php($now = $state($ad))
            <li class="wh-card" id="ad-{{ $ad->id }}">
                @if ($ad->add_type === 'video_promotion')<video class="wg-picture" src="{{ $ad->video_attachment_full_url }}" controls preload="none" style="aspect-ratio: 2"></video>
                @else<div class="wg-cover"><img class="wg-picture" src="{{ $ad->cover_image_full_url }}" alt="" loading="lazy" style="aspect-ratio: 2"><img src="{{ $ad->profile_image_full_url }}" alt="" loading="lazy" width="58" height="58"></div>@endif
                <div class="wg-top"><div><h2>{{ $shown($ad, 'title') }}</h2><p>{{ __('panel.off_dates', ['from' => OfferWords::day($ad->start_date), 'to' => OfferWords::day($ad->end_date)]) }}</p></div><span class="wm-state" data-state="{{ $tone[$now] ?? '' }}">{{ __("panel.ad_state_$now") }}</span></div>
                @if ($shown($ad, 'description'))<p class="wg-small">{{ \Illuminate\Support\Str::limit($shown($ad, 'description'), 140) }}</p>@endif
                @if ($now === 'denied' && $ad->cancellation_note)<p class="wg-small wp-bad">{{ $ad->cancellation_note }}</p>@endif
                @if ($now === 'paused' && $ad->pause_note)<p class="wg-small">{{ $ad->pause_note }}</p>@endif
                <div class="wm-row">
                    @if ($now === 'running' || $now === 'paused')<form action="{{ route('vendor.advertisement.status', $ad->id) }}" data-send>@csrf<input type="hidden" name="status" value="{{ $now === 'paused' ? 'approved' : 'paused' }}"><button class="wp-plain">{{ __($now === 'paused' ? 'panel.offer_resume' : 'panel.offer_pause') }}</button></form>@endif
                    @if ($now === 'ended')@if ($canAdd)<button type="button" class="wp-plain" data-open="wg-ad" data-fill="{{ $fill($ad, false) }}" data-pictures="{{ $pictures($ad) }}" data-action="{{ route('vendor.advertisement.copyAddPost', $ad->id) }}">{{ __('panel.ad_again') }}</button>@endif
                    @else<button type="button" class="wp-link" data-open="wg-ad" data-fill="{{ $fill($ad, true) }}" data-pictures="{{ $pictures($ad) }}" data-action="{{ route('vendor.advertisement.update', $ad->id) }}" data-method="PUT" data-title="{{ __('panel.ad_edit') }}">{{ __('panel.edit') }}</button>@endif
                    <form action="{{ route('vendor.advertisement.destroy', $ad->id) }}" data-send data-ask="{{ __('panel.ad_delete_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                </div>
            </li>
        @endforeach
    </ul>
    @include('vendor-views.money._pages', ['list' => $ads])

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-ad" aria-labelledby="wg-ad-title">
        <form action="{{ $canAdd ? route('vendor.advertisement.store') : '' }}" data-send data-ad="{{ __('panel.ad_wrong_title') }}" novalidate>
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="store_id" value="{{ \App\CentralLogics\Helpers::get_store_id() }}">
            @foreach (['default', 'en', 'ar'] as $language)<input type="hidden" name="lang[]" value="{{ $language }}">@endforeach
            <header><h2 id="wg-ad-title">{{ __('panel.ad_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg">
                <legend>{{ __('panel.ad_type') }}</legend>
                <label><input type="radio" name="advertisement_type" value="store_promotion" checked><span>{{ __('panel.ad_type_store') }}</span></label>
                <label><input type="radio" name="advertisement_type" value="video_promotion"><span>{{ __('panel.ad_type_video') }}</span></label>
            </fieldset>
            <div class="wg-pictures" data-for="store_promotion">
                @include('vendor-views.grow._picture', ['name' => 'cover_image', 'label' => __('panel.ad_cover'), 'about' => __('panel.ad_cover_about'), 'ratio' => 2])
                @include('vendor-views.grow._picture', ['name' => 'profile_image', 'label' => __('panel.ad_logo'), 'about' => __('panel.ad_logo_about'), 'ratio' => 1])
            </div>
            <label class="wm-field" data-for="video_promotion"><span>{{ __('panel.ad_video') }} <small>{{ __('panel.ad_video_about') }}</small></span><input type="file" name="video_attachment" accept="video/mp4,video/webm,video/x-matroska,.mkv" data-max="5120" data-wrong="{{ __('panel.ad_wrong_big') }}"></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.ad_title_en') }}</span><input name="title[1]" maxlength="255" dir="ltr" lang="en"></label>
                <label class="wm-field"><span>{{ __('panel.ad_title_ar') }}</span><input name="title[2]" maxlength="255" dir="rtl" lang="ar"></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_en') }}</span><textarea name="description[1]" rows="2" maxlength="1000" dir="ltr" lang="en"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_ar') }}</span><textarea name="description[2]" rows="2" maxlength="1000" dir="rtl" lang="ar"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="from" min="{{ date('Y-m-d') }}" value="{{ date('Y-m-d') }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="until" min="{{ date('Y-m-d') }}" value="{{ now()->addDays(13)->toDateString() }}"></label>
            </div>
            <div data-for="store_promotion">
                <label class="wg-check"><input type="checkbox" name="rating" value="1" checked><span>{{ __('panel.ad_rating') }}</span></label>
                <label class="wg-check"><input type="checkbox" name="review" value="1" checked><span>{{ __('panel.ad_reviews') }}</span></label>
            </div>
            <p class="wg-small">{{ __('panel.ad_send_about') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.ad_send') }}</button>
        </form>
    </dialog>
@endsection
