{{-- Stores that want to join (AD-5): one after another, with what to look at first. --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\StoreDeskController;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.stores.applications', array_filter($with + ['show' => $show === 'refused' ? $show : null, 'q' => $typed]));
    $plan = $one?->store_sub_update_application;
@endphp
@section('title', __('admin.tab_applications'))
@include('admin-views.stores._files')
@section('content')
    <div class="mo as">
        <div class="ao-head"><h1>{{ $show === 'waiting' && $rows->total() ? trans_choice('admin.app_title', $rows->total(), ['count' => $rows->total()]) : __('admin.tab_applications') }}</h1></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.stores_which') }}">
                    @foreach (['waiting', 'refused'] as $each)<a href="{{ route('admin.stores.applications', $each === 'refused' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.app_$each") }}</a>@endforeach
                </nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'refused')<input type="hidden" name="show" value="refused">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.stores_find') }}" aria-label="{{ __('admin.stores_find') }}"></form>
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.app_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)
                        <li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one->id === $row->id) aria-current="page" @endif>
                            @include('admin-views.stores._logo', ['name' => (string) $row->name, 'logo' => $row->getRawOriginal('logo') ? $row->logo_full_url : null])
                            <span><b dir="auto">{{ $row->name }}</b><small>{{ StoreDesk::kind($row->module_id) }} · {{ StoreOrderBoard::day($row->created_at) }}</small></span></a></li>
                    @endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)
                <div class="mo-one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="as-name">
                        <header>
                            @include('admin-views.stores._logo', ['name' => (string) $one->name, 'logo' => $one->getRawOriginal('logo') ? $one->logo_full_url : null])
                            <div><h2 id="as-name" dir="auto">{{ $one->name }}</h2><small>{{ StoreDesk::kind($one->module_id) }} · {{ __('admin.app_asked', ['date' => StoreOrderBoard::day($one->created_at)]) }}</small></div>
                            @if ($one->phone)<a class="wb-square" href="tel:{{ $one->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                        </header>
                        <div class="as-look">
                            @forelse ($look as [$tone, $words])
                                <div class="ao-tip mo-hint" data-tone="{{ $tone }}">{{ $icon('warn') }}<p><b>{{ $words }}</b></p></div>
                            @empty
                                <div class="ao-tip mo-hint" data-tone="">{{ $icon('check') }}<p><b>{{ __('admin.look_fine') }}</b></p></div>
                            @endforelse
                        </div>
                        <dl class="mo-parts">
                            @foreach (array_filter([
                                'panel.name_en' => $texts['name']['en'] ?? null, 'panel.name_ar' => $texts['name']['ar'] ?? null,
                                'admin.col_zone' => $one->zone?->display_name ?: $one->zone?->name, 'admin.app_address' => $texts['address'][app()->getLocale() === 'ar' ? 'ar' : 'en'] ?: ($texts['address']['en'] ?: $texts['address']['ar']),
                                'admin.col_owner' => trim("{$one->vendor?->f_name} {$one->vendor?->l_name}"), 'admin.col_email' => $one->vendor?->email, 'admin.col_phone' => $one->phone,
                                'admin.new_tax' => $one->tin, 'admin.new_tax_day' => $one->tin_expire_date ? StoreDesk::day($one->tin_expire_date) : null, 'admin.app_plan' => $plan?->package?->package_name,
                            ]) as $label => $value)<div><dt>{{ __($label) }}</dt><dd dir="auto">{{ $value }}</dd></div>@endforeach
                            @if (is_numeric($one->latitude) && is_numeric($one->longitude))<div><dt>{{ __('admin.app_place') }}</dt><dd><a class="wm-a" href="https://www.google.com/maps?q={{ (float) $one->latitude }},{{ (float) $one->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('admin.app_map') }}</a></dd></div>@endif
                            @if ($one->getRawOriginal('tin_certificate_image'))<div><dt>{{ __('admin.app_paper') }}</dt><dd><a class="wm-a" href="{{ $one->tin_certificate_image_full_url }}" target="_blank" rel="noopener noreferrer">{{ __('admin.paper_open') }}</a></dd></div>@endif
                        </dl>
                        <div class="mo-do ao-last">
                            <button type="button" class="wb-go" data-show="as-yes">{{ __('admin.app_yes') }}</button>
                            @if ($show === 'waiting')<button type="button" class="wb-plain" data-show="as-no">{{ __('admin.app_no') }}</button>@endif
                        </div>
                        <form class="wb-ask" id="as-yes" action="{{ route('admin.stores.decide', $one->id) }}" data-send novalidate hidden>
                            @csrf
                            <input type="hidden" name="yes" value="1">
                            <p>{{ __('admin.app_yes_sure', ['name' => $one->name]) }}</p>
                            @if ($plan)
                                <small>{{ __('admin.app_yes_plan') }}</small>
                            @else
                                <label>{{ __('admin.deal_percent') }}<input name="commission" inputmode="decimal" maxlength="6" dir="ltr" placeholder="{{ StoreDeskController::percent($usual) }}" autocomplete="off"></label>
                                <small>{{ __('admin.deal_empty', ['percent' => StoreDeskController::percent($usual)]) }}</small>
                            @endif
                            <p class="ao-wrong" role="alert" hidden></p>
                            <div><button class="wb-go">{{ __('admin.app_yes') }}</button><button type="button" class="wb-plain" data-show="as-yes">{{ __('panel.cancel') }}</button></div>
                        </form>
                        @if ($show === 'waiting')
                            <form class="wb-ask" id="as-no" action="{{ route('admin.stores.decide', $one->id) }}" data-send novalidate hidden>
                                @csrf
                                <input type="hidden" name="yes" value="0">
                                <p>{{ __('admin.app_no_sure', ['name' => $one->name]) }}</p><small>{{ __('admin.app_no_about') }}</small>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __('admin.app_no') }}</button><button type="button" class="wb-plain" data-show="as-no">{{ __('panel.cancel') }}</button></div>
                            </form>
                        @endif
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection
