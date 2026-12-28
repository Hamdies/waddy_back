{{-- A new store in three short steps (AD-5). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\StoreDeskController;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_store_add'))
@include('admin-views.stores._files', ['map' => true])
@section('content')
    <div class="mo as as-narrow">
        <div class="ao-head"><h1>{{ __('admin.page_store_add') }}</h1></div>
        <ol class="as-steps" aria-label="{{ __('admin.page_store_add') }}">@foreach (['store', 'place', 'owner'] as $step => $name)<li><button type="button" data-step="{{ $step }}" @if ($step === 0) aria-current="step" @else disabled @endif><i>{{ $step + 1 }}</i>{{ __("admin.new_$name") }}</button></li>@endforeach</ol>
        <form class="wh-card ws-card" id="as-new" action="{{ route('admin.stores.store') }}" data-send data-missing="{{ __('admin.new_missing', ['name' => ':name']) }}" novalidate>
            @csrf
            <fieldset data-page>
                <legend class="wh-said">{{ __('admin.new_store') }}</legend>
                <fieldset class="wg-seg"><legend>{{ __('admin.new_kind') }}</legend>
                    @foreach ($kinds as $kind)<label><input type="radio" name="kind" value="{{ $kind->id }}" required data-need="{{ __('admin.new_kind') }}"><span>{{ \App\Services\AdminPanel\StoreDesk::kind($kind->id) }}</span></label>@endforeach
                </fieldset>
                <div class="wg-pictures ws-pictures">
                    @include('vendor-views.grow._picture', ['name' => 'cover_photo', 'label' => __('panel.shop_cover'), 'about' => __('admin.new_later'), 'ratio' => '2 / 1'])
                    @include('vendor-views.grow._picture', ['name' => 'logo', 'label' => __('panel.shop_logo'), 'about' => __('panel.shop_logo_about'), 'ratio' => '1'])
                </div>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('panel.name_ar') }}</span><input name="name_ar" maxlength="191" dir="rtl" lang="ar" autocomplete="off" data-one="name" data-need="{{ __('admin.new_name') }}"></label>
                    <label class="wm-field"><span>{{ __('panel.name_en') }}</span><input name="name_en" maxlength="191" dir="ltr" lang="en" autocomplete="off" data-one="name" data-need="{{ __('admin.new_name') }}"></label>
                </div>
                <small class="as-count">{{ __('admin.new_one_language') }}</small>
            </fieldset>
            <fieldset data-page hidden>
                <legend class="wh-said">{{ __('admin.new_place') }}</legend>
                @include('admin-views.stores._place', ['latitude' => null, 'longitude' => null])
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('panel.address_ar') }}</span><textarea name="address_ar" rows="2" maxlength="1000" dir="rtl" lang="ar" data-one="address" data-need="{{ __('admin.app_address') }}"></textarea></label>
                    <label class="wm-field"><span>{{ __('panel.address_en') }}</span><textarea name="address_en" rows="2" maxlength="1000" dir="ltr" lang="en" data-one="address" data-need="{{ __('admin.app_address') }}"></textarea></label>
                </div>
                <small class="as-count">{{ __('admin.new_one_language') }}</small>
            </fieldset>
            <fieldset data-page hidden>
                <legend class="wh-said">{{ __('admin.new_owner') }}</legend>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.first_name') }}</span><input name="f_name" maxlength="100" autocomplete="off" dir="auto" required data-need="{{ __('admin.first_name') }}"></label>
                    <label class="wm-field"><span>{{ __('admin.last_name') }}</span><input name="l_name" maxlength="100" autocomplete="off" dir="auto"></label>
                    <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" maxlength="20" dir="ltr" autocomplete="off" placeholder="+20 10 0000 0000" required data-need="{{ __('panel.phone') }}"></label>
                    <label class="wm-field"><span>{{ __('admin.owner_email') }}</span><input type="email" name="email" maxlength="100" dir="ltr" autocomplete="off" required data-need="{{ __('admin.owner_email') }}"></label>
                </div>
                @include('admin-views.stores._password', ['needed' => true])
                <label class="wm-field"><span>{{ __('admin.deal_percent') }}</span><input name="commission" placeholder="{{ StoreDeskController::percent($usual) }}" inputmode="decimal" autocomplete="off" maxlength="6" dir="ltr"><small>{{ __('admin.deal_empty', ['percent' => StoreDeskController::percent($usual)]) }}</small></label>
                <details class="wg-more"><summary><span><b>{{ __('admin.new_tax') }}</b> <small>{{ __('admin.new_later') }}</small></span></summary>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.new_tax') }}</span><input name="tin" maxlength="100" dir="ltr" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.new_tax_day') }}</span><input type="date" name="tin_expire_date"></label>
                    </div>
                </details>
            </fieldset>
            <p class="wp-wrong" role="alert" hidden></p>
            <div class="as-next"><button type="button" class="wb-plain" data-back hidden>{{ __('admin.new_back') }}</button><button type="button" class="wp-go" data-next>{{ __('admin.new_next') }}</button><button class="wp-go" data-last hidden>{{ __('admin.new_add') }}</button></div>
        </form>
    </div>
@endsection
