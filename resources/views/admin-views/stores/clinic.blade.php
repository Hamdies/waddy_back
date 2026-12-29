{{-- One vet clinic, or a new one: the same form for one in the app and one that asked to be (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Models\VetClinic;
    use App\Services\AdminPanel\ClinicDesk;
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $in = !$clinic || $clinic->status === VetClinic::STATUS_APPROVED;
    $title = $clinic ? $clinic->localizedName() : __('admin.vc_add');
    $at = fn ($value) => $value === null ? null : rtrim(rtrim(number_format((float) $value, 6, '.', ''), '0'), '.');
    $vets = $clinic?->vets ?? [];
@endphp
@section('title', $title)
@include('admin-views.grow._files', ['map' => true, 'areas' => [], 'zoned' => false])
@section('content')
    <div class="mo as pe gr">
        <a class="wp-link gr-back" href="{{ $in ? route('admin.stores.clinics') : route('admin.stores.clinics.applications', array_filter(['show' => $clinic->isPending() ? null : 'refused', 'open' => $clinic->id])) }}">{{ __($in ? 'admin.page_vets' : 'admin.vc_back_asked') }}</a>
        <div class="ao-head"><div><h1 dir="auto">{{ $title }}</h1>@unless ($in)<p class="al-about">{{ __('admin.vc_not_in') }}</p>@endunless</div></div>
        <div @class(['as-two' => $clinic, 'as-narrow' => !$clinic])>
            <form class="gr-clinic" action="{{ $clinic ? route('admin.stores.clinics.save', $clinic->id) : route('admin.stores.clinics.add') }}" data-send novalidate>
                @csrf
                <section class="wh-card gr-place">
                    <div class="wg-pictures ws-pictures">
                        @include('vendor-views.grow._picture', ['name' => 'cover', 'label' => __('admin.sp_cover'), 'about' => __('admin.vc_cover_about'), 'ratio' => '2 / 1', 'pictureNow' => $clinic?->coverUrl()])
                        @include('vendor-views.grow._picture', ['name' => 'logo', 'label' => __('admin.vc_logo'), 'about' => __('admin.vc_logo_about'), 'ratio' => '1', 'pictureNow' => $clinic?->logoUrl()])
                    </div>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name" value="{{ $clinic?->name }}" maxlength="200" dir="auto" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name_ar" value="{{ $clinic?->name_ar }}" maxlength="200" dir="rtl" lang="ar" autocomplete="off"></label>
                    </div>
                    <small class="as-count">{{ __('admin.sp_one_language') }}</small>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.sp_text_en') }}</span><textarea name="description" rows="4" maxlength="2000" dir="auto">{{ $clinic?->description }}</textarea></label>
                        <label class="wm-field"><span>{{ __('admin.sp_text_ar') }}</span><textarea name="description_ar" rows="4" maxlength="2000" dir="rtl" lang="ar">{{ $clinic?->description_ar }}</textarea></label>
                        <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $clinic?->phone }}" maxlength="30" dir="ltr" autocomplete="off"><small>{{ __('admin.vc_phone_about') }}</small></label>
                        <label class="wm-field"><span>{{ __('admin.sp_instagram') }} <small>{{ __('panel.optional') }}</small></span><input name="instagram" value="{{ $clinic?->instagram }}" maxlength="255" dir="ltr" autocomplete="off" placeholder="@name"></label>
                    </div>
                    <label class="wm-field"><span>{{ __('admin.sp_website') }} <small>{{ __('panel.optional') }}</small></span><input name="website" value="{{ $clinic?->website }}" maxlength="255" dir="ltr" autocomplete="off" inputmode="url"></label>
                </section>
                <section class="wh-card gr-place">
                    <h2>{{ __('admin.vc_where') }}</h2>
                    @include('admin-views.stores._place', ['latitude' => $at($clinic?->latitude), 'longitude' => $at($clinic?->longitude)])
                    <label class="wm-field"><span>{{ __('admin.sp_address') }} <small>{{ __('panel.optional') }}</small></span><input name="address" value="{{ $clinic?->address }}" maxlength="500" dir="auto" autocomplete="off"></label>
                </section>
                <section class="wh-card" data-week>
                    <div class="wg-top"><div><h2>{{ __('panel.hours') }}</h2><p>{{ __('admin.vc_hours_about') }}</p></div></div>
                    <ul class="gr-week">@foreach (ClinicDesk::week($clinic) as $day => $said)
                        @php $kind = is_array($said) ? 'hours' : (string) $said; @endphp
                        <li data-day>
                            <b>{{ ClinicDesk::dayName($day) }}</b>
                            <select name="week[{{ $day }}][kind]" aria-label="{{ __('admin.vc_day_kind', ['day' => ClinicDesk::dayName($day)]) }}"><option value="">{{ __('admin.vc_not_said') }}</option>@foreach (['hours', 'all', 'closed'] as $each)<option value="{{ $each }}" @selected($kind === $each)>{{ __("admin.vc_kind_$each") }}</option>@endforeach</select>
                            <span @if ($kind !== 'hours') hidden @endif><input type="time" name="week[{{ $day }}][open]" value="{{ is_array($said) ? $said[0] : '' }}" aria-label="{{ ClinicDesk::dayName($day) }}: {{ __('panel.hours_opens') }}"><i aria-hidden="true">–</i><input type="time" name="week[{{ $day }}][close]" value="{{ is_array($said) ? $said[1] : '' }}" aria-label="{{ ClinicDesk::dayName($day) }}: {{ __('panel.hours_closes') }}"></span>
                            @if ($loop->first)<button type="button" class="wp-link" data-week-copy>{{ __('admin.vc_copy') }}</button>@endif
                        </li>
                    @endforeach</ul>
                </section>
                <section class="wh-card">
                    <h2>{{ __('admin.vc_pets') }}</h2>
                    <fieldset class="gr-ticks" aria-label="{{ __('admin.vc_pets') }}">@foreach (VetClinic::SPECIES as $pet)<label class="ws-row"><input type="checkbox" name="species[]" value="{{ $pet }}" @checked(in_array($pet, $clinic?->species ?? [], true))><span>{{ __("messages.clinic_species_$pet") }}</span></label>@endforeach</fieldset>
                    <small>{{ __('admin.vc_pets_about') }}</small>
                </section>
                <section class="wh-card">
                    <div class="wg-top"><div><h2>{{ __('admin.vc_services') }}</h2><p>{{ __('admin.vc_services_about') }}</p></div></div>
                    <ul class="gr-services">@foreach (VetClinic::SERVICES as $service)
                        @php
                            $has = in_array($service, $clinic?->services ?? [], true);
                            $label = __("messages.clinic_service_$service");
                        @endphp
                        <li><label class="ws-row"><input type="checkbox" name="services[]" value="{{ $service }}" data-shows @checked($has)><span>{{ $label }}</span></label><input name="service_prices[{{ $service }}]" value="{{ isset($clinic?->service_prices[$service]) ? PromoDesk::number((float) $clinic->service_prices[$service]) : '' }}" inputmode="decimal" maxlength="8" dir="ltr" autocomplete="off" placeholder="{{ __('admin.vc_from') }}" aria-label="{{ __('admin.vc_price_of', ['service' => $label]) }}" @if (!$has) hidden @endif></li>
                    @endforeach</ul>
                </section>
                <section class="wh-card">
                    <div class="wg-top"><div><h2>{{ __('admin.vc_vets') }}</h2><p>{{ __('admin.vc_vets_about', ['count' => VetClinic::MAX_VETS]) }}</p></div></div>
                    @for ($i = 0; $i < VetClinic::MAX_VETS; $i++)<div class="gr-vet" @if ($i > count($vets)) hidden @endif>
                        <label class="wm-field"><span>{{ __('admin.vc_vet_name') }}</span><input name="vets[{{ $i }}][name]" value="{{ $vets[$i]['name'] ?? '' }}" maxlength="80" dir="auto" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.vc_vet_role') }}</span><input name="vets[{{ $i }}][role]" value="{{ $vets[$i]['role'] ?? '' }}" maxlength="80" dir="auto" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.vc_vet_years') }}</span><input name="vets[{{ $i }}][years]" value="{{ $vets[$i]['years'] ?? '' }}" inputmode="numeric" maxlength="2" dir="ltr" autocomplete="off"></label>
                    </div>@endfor
                    @if (count($vets) + 1 < VetClinic::MAX_VETS)<button type="button" class="wp-link" data-next-row=".gr-vet">{{ __('admin.vc_vet_add') }}</button>@endif
                </section>
                <div class="gr-save"><p class="wp-wrong" role="alert" hidden></p><button class="wp-go">{{ __($clinic ? 'panel.save' : 'admin.vc_add') }}</button></div>
            </form>
            @if ($clinic)<div class="as-side">
                @if ($in)<section class="wh-card"><div class="gr-on-row"><p><b>{{ __('admin.vc_in_app') }}</b><small>{{ __('admin.vc_in_app_about') }}</small></p>@include('vendor-views.grow._switch', ['url' => route('admin.stores.clinics.turn', $clinic->id), 'on' => $clinic->is_active, 'label' => __('admin.vc_switch', ['name' => $title])])</div></section>@endif
                @if ($clinic->contact_name || $clinic->contact_phone || $clinic->contact_email)<section class="wh-card"><h2>{{ __('admin.vc_person') }}</h2><p class="wg-small">{{ __('admin.vc_person_about') }}</p>@include('admin-views.stores._clinic_person')</section>@endif
                <section class="wh-card"><dl class="gr-facts"><div><dt>{{ __($clinic->contact_name ? 'admin.vc_asked' : 'admin.vc_since') }}</dt><dd>{{ StoreOrderBoard::day($clinic->created_at) }}</dd></div>@if ($clinic->reviewed_at)<div><dt>{{ __('admin.vc_answered') }}</dt><dd>{{ StoreOrderBoard::day($clinic->reviewed_at) }}</dd></div>@endif</dl>
                    <form action="{{ route('admin.stores.clinics.drop', $clinic->id) }}" data-send data-ask="{{ __('admin.vc_drop_ask', ['name' => $title]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('admin.vc_drop') }}</button></form></section>
            </div>@endif
        </div>
    </div>
@endsection
