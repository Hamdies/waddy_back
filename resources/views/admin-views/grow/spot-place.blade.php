{{-- One place of Waddy Spots, or a new one, perhaps from what a customer sent in (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\SpotsDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $names = $place ? SpotsDesk::words($place, 'title') : ['en' => '', 'ar' => ''];
    $texts = $place ? SpotsDesk::words($place, 'description') : ['en' => '', 'ar' => ''];
    if ($idea) {
        // Written in whatever language the customer used.
        $names[preg_match('/\p{Arabic}/u', $idea->title) ? 'ar' : 'en'] = $idea->title;
        $texts[preg_match('/\p{Arabic}/u', (string) $idea->description) ? 'ar' : 'en'] = (string) $idea->description;
    }
    $from = $place ?? $idea;
    $title = $place ? SpotsDesk::name($place) : __('admin.sp_place_new');
    $at = fn ($value) => $value === null ? null : rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
@endphp
@section('title', $title)
@include('admin-views.grow._files', ['map' => true, 'areas' => [], 'zoned' => false])
@section('content')
    <div class="mo as pe gr">
        <a class="wp-link gr-back" href="{{ route($idea ? 'admin.grow.spots.ideas' : 'admin.grow.spots.places') }}">{{ __($idea ? 'admin.page_spots_ideas' : 'admin.page_spots_places') }}</a>
        <div class="ao-head"><div><h1 dir="auto">{{ $title }}</h1>@if ($idea)<p class="al-about">{{ __('admin.sp_from_idea', ['name' => $idea->user ? \App\Services\AdminPanel\OrderBoard::name($idea->user) : __('admin.sp_who_gone')]) }}</p>@endif</div></div>
        <div @class(['as-two' => $place, 'as-narrow' => !$place])>
            <form class="wh-card gr-place" action="{{ $place ? route('admin.grow.spots.place.save', $place->id) : route('admin.grow.spots.places.add') }}" data-send novalidate>
                @csrf
                @if ($idea)<input type="hidden" name="idea" value="{{ $idea->id }}">@endif
                <div class="wg-pictures ws-pictures">
                    @include('vendor-views.grow._picture', ['name' => 'cover_image', 'label' => __('admin.sp_cover'), 'about' => __('admin.sp_cover_about'), 'ratio' => '2 / 1', 'pictureNow' => $place ? SpotsDesk::picture('places', $place->raw_cover_image) : null])
                    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('admin.sp_picture'), 'about' => __('admin.sp_picture_about'), 'ratio' => '1', 'pictureNow' => $place ? SpotsDesk::picture('places', $place->raw_image) : ($idea ? SpotsDesk::picture('place_submissions', $idea->image) : null)])
                </div>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name_en" value="{{ $names['en'] }}" maxlength="200" dir="ltr" lang="en" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name_ar" value="{{ $names['ar'] }}" maxlength="200" dir="rtl" lang="ar" autocomplete="off"></label>
                </div>
                <small class="as-count">{{ __('admin.sp_one_language') }}</small>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.sp_text_en') }}</span><textarea name="text_en" rows="4" maxlength="2000" dir="ltr" lang="en">{{ $texts['en'] }}</textarea></label>
                    <label class="wm-field"><span>{{ __('admin.sp_text_ar') }}</span><textarea name="text_ar" rows="4" maxlength="2000" dir="rtl" lang="ar">{{ $texts['ar'] }}</textarea></label>
                    <label class="wm-field"><span>{{ __('admin.sp_kind') }}</span><select name="kind"><option value="">{{ __('admin.sp_choose') }}</option>@foreach ($kinds as $kind)<option value="{{ $kind->id }}" @selected($kind->id === $from?->category_id)>{{ $kind->localized_name }}</option>@endforeach</select></label>
                    <label class="wm-field"><span>{{ __('admin.sp_area') }}</span><select name="area"><option value="">{{ __('admin.sp_no_area') }}</option>@foreach ($areas as $area)<option value="{{ $area->id }}" @selected($area->id === $place?->zone_id)>{{ $area->localized_display_name }}</option>@endforeach</select></label>
                </div>
                @include('admin-views.stores._place', ['latitude' => $at($from?->latitude), 'longitude' => $at($from?->longitude)])
                <label class="wm-field"><span>{{ __('admin.sp_address') }} <small>{{ __('panel.optional') }}</small></span><input name="address" value="{{ $from?->address }}" maxlength="500" dir="auto" autocomplete="off"></label>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('panel.phone') }} <small>{{ __('panel.optional') }}</small></span><input type="tel" name="phone" value="{{ $from?->phone }}" maxlength="30" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.sp_instagram') }} <small>{{ __('panel.optional') }}</small></span><input name="instagram" value="{{ $from?->instagram }}" maxlength="255" dir="ltr" autocomplete="off" placeholder="@name"></label>
                    <label class="wm-field"><span>{{ __('admin.sp_website') }} <small>{{ __('panel.optional') }}</small></span><input name="website" value="{{ $from?->website }}" maxlength="255" dir="ltr" autocomplete="off" inputmode="url"></label>
                    <label class="wm-field"><span>{{ __('admin.sp_cap') }} <small>{{ __('panel.optional') }}</small></span><input name="cap" value="{{ $place?->prize_value_cap ? PromoDesk::number((float) $place->prize_value_cap) : '' }}" inputmode="decimal" maxlength="8" dir="ltr" autocomplete="off" placeholder="{{ PromoDesk::number((float) config('placestovisit.prize.value_cap', 60)) }}"><small>{{ __('admin.sp_cap_about') }}</small></label>
                </div>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __($idea ? 'admin.sp_idea_accept' : ($place ? 'panel.save' : 'admin.sp_place_add')) }}</button>
            </form>
            @if ($place)<div class="as-side">
                <section class="wh-card"><div class="gr-on-row"><p><b>{{ __('admin.sp_in_race') }}</b><small>{{ __('admin.sp_in_race_about') }}</small></p>@include('vendor-views.grow._switch', ['url' => route('admin.grow.spots.place.turn', $place->id), 'on' => $place->is_active, 'label' => __('admin.sp_place_switch', ['name' => $title])])</div></section>
                <section class="wh-card"><h2>{{ __('admin.sp_numbers') }}</h2>
                    <dl class="gr-facts">@foreach ([['sp_votes_week', number_format($numbers['week'])], ['sp_votes_all', number_format($numbers['votes'])], ['sp_rating', $numbers['rating'] ? number_format($numbers['rating'], 1) . ' ★ (' . number_format($numbers['reviews']) . ')' : '–'], ['sp_wins', number_format($numbers['wins'])], ['sp_open_vouchers', number_format($numbers['open'])]] as [$word, $value])<div><dt>{{ __("admin.$word") }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
                    <a class="wp-link" href="{{ route('admin.grow.spots.votes', ['place' => $place->id]) }}">{{ __('admin.sp_see_votes') }}</a></section>
                <section class="wh-card"><h2>{{ __('admin.sp_link') }}</h2><p class="wg-small">{{ __('admin.sp_link_about') }}</p>
                    @if ($place->redeem_url)<div class="wm-row"><button type="button" class="wp-plain" data-copy="{{ $place->redeem_url }}" data-said="{{ __('admin.sp_link_copied') }}">{{ __('admin.sp_link_copy') }}</button><a class="wp-link" href="{{ $place->redeem_url }}" target="_blank" rel="noopener noreferrer">{{ __('admin.sp_link_open') }}</a></div>@endif
                    <form action="{{ route('admin.grow.spots.place.link', $place->id) }}" data-send @if ($place->redeem_url) data-ask="{{ __('admin.sp_link_ask') }}" @endif>@csrf<button class="wp-link">{{ __($place->redeem_url ? 'admin.sp_link_change' : 'admin.sp_link_make') }}</button></form></section>
                <section class="wh-card"><h2>{{ __('admin.sp_pictures') }}</h2><p class="wg-small">{{ __('admin.sp_pictures_about') }}</p>
                    @if ($place->images->isNotEmpty())<ul class="gr-shots">@foreach ($place->images as $picture)<li><img src="{{ SpotsDesk::picture('places', $picture->getRawOriginal('image')) }}" alt="" width="96" height="96" loading="lazy"><form action="{{ route('admin.grow.spots.place.picture.drop', [$place->id, $picture->id]) }}" data-send data-ask="{{ __('admin.sp_picture_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></li>@endforeach</ul>@endif
                    <button type="button" class="wp-plain" data-open="gr-shot" data-fill="{}">{{ __('admin.sp_picture_add') }}</button></section>
                <section class="wh-card">@if ($kept)<p class="wg-small">{{ __('admin.sp_place_kept') }}</p>@else<form action="{{ route('admin.grow.spots.place.drop', $place->id) }}" data-send data-ask="{{ __('admin.sp_place_ask', ['name' => $title]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('admin.sp_place_drop') }}</button></form>@endif</section>
            </div>@endif
        </div>
    </div>
    @if ($place)<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-shot" aria-labelledby="gr-shot-title">
        <form action="{{ route('admin.grow.spots.place.picture', $place->id) }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-shot-title">{{ __('admin.sp_picture_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('vendor-views.grow._picture', ['name' => 'picture', 'label' => __('admin.sp_picture_choose'), 'about' => __('admin.sp_picture_kinds'), 'ratio' => '4 / 3'])
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>@endif
@endsection
