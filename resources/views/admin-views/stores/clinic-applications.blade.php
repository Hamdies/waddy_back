{{-- Vet clinics that asked to be in the Pets app (AD-7): one after another, with what to look at first. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\ClinicDesk;
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.stores.clinics.applications', array_filter($with + ['show' => $show === 'refused' ? $show : null, 'q' => $typed]));
    $list = fn (array $words) => implode(__('panel.comma'), $words);
@endphp
@section('title', __('admin.vc_applications'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head"><h1>{{ $show === 'waiting' && $rows->total() ? trans_choice('admin.need_clinics', $rows->total(), ['count' => $rows->total()]) : __('admin.vc_applications') }}</h1><div class="wm-row"><button type="button" class="wp-plain" data-copy="{{ route('vet-clinic.landing') }}" data-said="{{ __('admin.sp_link_copied') }}">{{ __('admin.vc_link_copy') }}</button><a class="wp-link" href="{{ route('vet-clinic.landing') }}" target="_blank" rel="noopener noreferrer">{{ __('admin.vc_link_open') }}</a></div></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.sp_which') }}">@foreach (['waiting', 'refused'] as $each)<a href="{{ route('admin.stores.clinics.applications', $each === 'refused' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.app_$each") }}</a>@endforeach</nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'refused')<input type="hidden" name="show" value="refused">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.vc_find') }}" aria-label="{{ __('admin.vc_find') }}"></form>
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.vc_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)<li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one->id === $row->id) aria-current="page" @endif>
                        @include('admin-views.stores._logo', ['name' => $row->localizedName(), 'logo' => $row->logoUrl()])
                        <span><b dir="auto">{{ $row->localizedName() }}</b><small>{{ StoreOrderBoard::day($row->created_at) }}</small></span></a></li>@endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)<div class="mo-one">
                <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                <section class="wh-card" aria-labelledby="as-name">
                    <header>
                        @include('admin-views.stores._logo', ['name' => $one->localizedName(), 'logo' => $one->logoUrl()])
                        <div><h2 id="as-name" dir="auto">{{ $one->localizedName() }}</h2><small>{{ __('admin.app_asked', ['date' => StoreOrderBoard::day($one->created_at)]) }}</small></div>
                        @if ($one->contact_phone ?: $one->phone)<a class="wb-square" href="tel:{{ $one->contact_phone ?: $one->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                    </header>
                    <div class="as-look">
                        @forelse ($look as [$tone, $words])<div class="ao-tip mo-hint" data-tone="{{ $tone }}">{{ $icon('warn') }}<p><b>{{ $words }}</b></p></div>
                        @empty<div class="ao-tip mo-hint" data-tone="">{{ $icon('check') }}<p><b>{{ __('admin.look_fine') }}</b></p></div>@endforelse
                    </div>
                    @if ($one->coverUrl())<img class="gr-cover" src="{{ $one->coverUrl() }}" alt="{{ __('admin.sp_cover') }}" loading="lazy" onerror="this.remove()">@endif
                    <h3>{{ __('admin.vc_person') }}</h3>
                    @include('admin-views.stores._clinic_person', ['clinic' => $one])
                    <h3>{{ __('admin.vc_shown') }}</h3>
                    <dl class="mo-parts">
                        @foreach (array_filter([
                            'panel.name_en' => $one->name, 'panel.name_ar' => $one->name_ar, 'admin.sp_text_en' => $one->description, 'admin.sp_text_ar' => $one->description_ar,
                            'panel.phone' => $one->phone, 'admin.app_address' => $one->address, 'admin.sp_website' => $one->website, 'admin.sp_instagram' => $one->instagram,
                            'admin.vc_pets' => $list(array_map(fn ($pet) => __("messages.clinic_species_$pet"), $one->species ?? [])),
                            'admin.vc_services' => $list(array_map(fn ($service) => __("messages.clinic_service_$service") . (isset($one->service_prices[$service]) ? ' (' . StoreOrderBoard::money((float) $one->service_prices[$service]) . ')' : ''), $one->services ?? [])),
                            'admin.vc_vets' => $list(array_map(fn ($vet) => implode(' · ', array_filter([$vet['name'], $vet['role'] ?? null, isset($vet['years']) ? trans_choice('admin.vc_years', $vet['years'], ['count' => $vet['years']]) : null])), $one->vets ?? [])),
                        ]) as $label => $value)<div><dt>{{ __($label) }}</dt><dd dir="auto">{{ $value }}</dd></div>@endforeach
                        <div><dt>{{ __('admin.app_place') }}</dt><dd><a class="wm-a" href="https://www.google.com/maps?q={{ $one->latitude }},{{ $one->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('admin.app_map') }}</a></dd></div>
                    </dl>
                    @if (array_filter($week = ClinicDesk::week($one)))<h3>{{ __('panel.hours') }}</h3><dl class="gr-facts">@foreach ($week as $day => $said)<div><dt>{{ ClinicDesk::dayName($day) }}</dt><dd>{{ ClinicDesk::time($said) }}</dd></div>@endforeach</dl>@endif
                    @if ($show === 'refused' && $one->review_note)<div class="ao-tip mo-hint">{{ $icon('warn') }}<p><b>{{ __('admin.vc_note') }}</b><span dir="auto">{{ $one->review_note }}</span></p></div>@endif
                    <div class="mo-do ao-last">
                        <button type="button" class="wb-go" data-show="as-yes">{{ __('admin.app_yes') }}</button>
                        @if ($show === 'waiting')<button type="button" class="wb-plain" data-show="as-no">{{ __('admin.app_no') }}</button>@endif
                        <a class="wb-plain" href="{{ route('admin.stores.clinics.show', $one->id) }}">{{ __('admin.vc_correct') }}</a>
                    </div>
                    <form class="wb-ask" id="as-yes" action="{{ route('admin.stores.clinics.decide', $one->id) }}" data-send novalidate hidden>
                        @csrf
                        <input type="hidden" name="yes" value="1">
                        <p>{{ __('admin.vc_yes_sure', ['name' => $one->localizedName()]) }}</p><small>{{ __('admin.vc_yes_about') }}</small>
                        <p class="ao-wrong" role="alert" hidden></p>
                        <div><button class="wb-go">{{ __('admin.app_yes') }}</button><button type="button" class="wb-plain" data-show="as-yes">{{ __('panel.cancel') }}</button></div>
                    </form>
                    @if ($show === 'waiting')<form class="wb-ask" id="as-no" action="{{ route('admin.stores.clinics.decide', $one->id) }}" data-send novalidate hidden>
                        @csrf
                        <input type="hidden" name="yes" value="0">
                        <p>{{ __('admin.app_no_sure', ['name' => $one->localizedName()]) }}</p>
                        <label>{{ __('admin.vc_note') }}<textarea name="note" rows="2" maxlength="1000" dir="auto"></textarea></label><small>{{ __('admin.vc_note_about') }}</small>
                        <p class="ao-wrong" role="alert" hidden></p>
                        <div><button class="wb-go">{{ __('admin.app_no') }}</button><button type="button" class="wb-plain" data-show="as-no">{{ __('panel.cancel') }}</button></div>
                    </form>@endif
                </section>
            </div>@endif
        </div>
    </div>
@endsection
