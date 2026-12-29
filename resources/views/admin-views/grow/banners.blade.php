{{-- Pictures at the top of the customer app, and those on the stores' own pages (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\BannerDeskController;
    use App\Services\AdminPanel\StoreDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $theirs = $with['show'] === 'stores';
    $word = fn ($banner, $language) => (string) $banner->translations->where('key', 'title')->firstWhere('locale', $language)?->value;
    $zoneName = fn ($zone) => $zone->display_name ?: $zone->name;
@endphp
@section('title', __('admin.page_banners'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_banners') }}</h1><p class="al-about">{{ __($theirs ? 'admin.banners_stores_about' : 'admin.banners_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="gr-banner" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('panel.banner_new') }}</button>
        </div>
        @if ($counts['stores'] || $theirs)
            <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_banners') }}">@foreach ($counts as $show => $count)<a href="{{ route('admin.grow.banners', $show === 'stores' ? ['show' => 'stores'] : []) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.banners_$show") }} <b>{{ number_format($count) }}</b></a>@endforeach</nav>
        @endif
        @if ($counts[$with['show']] > 3)
            <div class="mo-filter"><form data-filter>
                @if ($theirs)<input type="hidden" name="show" value="stores">@endif
                <select name="kind" aria-label="{{ __('admin.col_kind') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach (['food', 'grocery', 'pets'] as $kind)<option value="{{ $kind }}" @selected($with['kind'] === $kind)>{{ __("admin.kind_$kind") }}</option>@endforeach</select>
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zoneName($zone) }}</option>@endforeach</select>@endif
            </form></div>
        @endif
        @if ($banners->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.banners_none') }}</p>
        @endif
        <ul class="wg-cards wg-wide">@foreach ($banners as $banner)
            @php
                $target = $targets[$banner->id] ?? null;
                $opens = $theirs ? 'store' : (array_search($banner->type, BannerDeskController::OPENS, true) ?: 'link');
                $title = $word($banner, app()->getLocale()) ?: (string) $banner->getRawOriginal('title');
                $fill = ['title_en' => $word($banner, 'en') ?: (string) $banner->getRawOriginal('title'), 'title_ar' => $word($banner, 'ar'), 'opens' => $opens, 'link' => $opens === 'link' ? (string) $banner->default_link : '', 'module' => (string) $banner->module_id, 'zone' => (string) $banner->zone_id, 'featured' => $banner->featured];
                $picks = [$opens => $target ? [['id' => $target['id'], 'text' => $target['name']]] : []];
            @endphp
            <li class="wh-card">
                <img class="wg-picture" src="{{ $banner->image_full_url }}" alt="" loading="lazy">
                <div class="wg-top"><div><h2 dir="auto">{{ $title }}</h2>
                    @if ($opens === 'link')<p>@if ($banner->default_link){{ __('admin.banner_to_link') }} <bdi dir="ltr">{{ $banner->default_link }}</bdi>@else{{ __('admin.banner_to_nothing') }}@endif</p>
                    @elseif (!$target)<p class="wp-bad">{{ __("admin.banner_gone_$opens") }}</p>
                    @else<p>{{ $theirs ? __('admin.banner_page_of') : __("admin.banner_to_$opens") }} @if ($target['url'])<a href="{{ $target['url'] }}" dir="auto">{{ $target['name'] }}</a>@else<bdi>{{ $target['name'] }}</bdi>@endif</p>@unless ($target['on'])<p class="wp-bad">{{ __("admin.banner_off_$opens") }}</p>@endunless
                    @endif</div>
                    @include('vendor-views.grow._switch', ['url' => route('admin.grow.banners.turn', $banner->id), 'on' => $banner->status, 'label' => __('panel.banner_switch', ['name' => $title])])</div>
                <p class="gr-tags"><span>{{ StoreDesk::kind($banner->module_id) }}</span><span>{{ $banner->zone_id ? ($banner->zone ? $zoneName($banner->zone) : '–') : __('admin.rep_every_zone') }}</span>@if ($banner->featured && !$theirs)<span>{{ __('admin.banner_first') }}</span>@endif</p>
                @unless ($theirs)<div class="wm-row">
                    <button type="button" class="wp-plain" data-open="gr-banner" data-fill="{{ json_encode($fill) }}" data-picks="{{ json_encode($picks) }}" data-pictures="{{ json_encode(['image' => $banner->image_full_url]) }}" data-action="{{ route('admin.grow.banners.save', $banner->id) }}" data-title="{{ __('panel.banner_edit') }}">{{ __('panel.edit') }}</button>
                    <form action="{{ route('admin.grow.banners.drop', $banner->id) }}" data-send data-ask="{{ __('panel.banner_delete_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                </div>@endunless
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $banners])
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-banner" aria-labelledby="gr-banner-title">
        <form action="{{ route('admin.grow.banners.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-banner-title">{{ __('panel.banner_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.banner_picture'), 'about' => __('admin.banner_shape'), 'ratio' => 3])
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="191" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" autocomplete="off"></label>
            </div>
            <fieldset class="wg-seg"><legend>{{ __('admin.banner_opens') }}</legend>
                @foreach (array_keys(BannerDeskController::OPENS) as $opens)<label><input type="radio" name="opens" value="{{ $opens }}" @checked($opens === 'store')><span>{{ __("admin.banner_opens_$opens") }}</span></label>@endforeach
            </fieldset>
            <div data-when="opens store">@include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'store', 'label' => __('admin.find_store'), 'one' => true, 'about' => __('admin.banner_store_about')])</div>
            <div data-when="opens product" hidden>@include('admin-views.grow._pick', ['what' => 'products', 'name' => 'product', 'label' => __('admin.find_product'), 'one' => true, 'about' => __('admin.banner_product_about')])</div>
            <div class="gr-link" data-when="opens link" hidden>
                <label class="wm-field"><span>{{ __('panel.banner_link') }}</span><input type="url" name="link" maxlength="255" dir="ltr" placeholder="https://"></label>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.col_kind') }}</span><select name="module">@foreach ($kinds as $kind)<option value="{{ $kind->id }}">{{ StoreDesk::kind($kind->id) }}</option>@endforeach</select></label>
                    <label class="wm-field"><span>{{ __('admin.rep_zone') }}</span><select name="zone">@unless ($mine)<option value="">{{ __('admin.rep_every_zone') }}</option>@endunless @foreach ($zones as $zone)<option value="{{ $zone->id }}">{{ $zoneName($zone) }}</option>@endforeach</select></label>
                </div>
            </div>
            <label class="wg-check"><input type="checkbox" name="featured" value="1"><span>{{ __('admin.banner_first_too') }}</span></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.banner_save') }}</button>
        </form>
    </dialog>
@endsection
