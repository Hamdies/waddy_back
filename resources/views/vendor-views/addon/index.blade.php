{{-- Extras a customer can add to a dish (RD-7). --}}
@extends('layouts.vendor.next')

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $language = fn ($code) => \Illuminate\Support\Facades\Lang::has("panel.language_$code") ? __("panel.language_$code") : \App\CentralLogics\Helpers::get_language_name($code);
    $fill = fn ($addon) => json_encode(['name' => $addon->name, 'price' => (float) $addon->price, 'category_id' => $addon->addon_category_id]
        + collect($languages)->mapWithKeys(fn ($code) => ["names[$code]" => $addon->names[$code] ?? ''])->all() + collect($taxes)->mapWithKeys(fn ($tax) => ["taxes[$tax->id]" => in_array((int) $tax->id, $addon->taxes, true)])->all());
@endphp

@section('title', __('panel.addons'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.addons') }}</h1>@if ($mayEdit)<button type="button" class="wp-go" data-open="addon" data-fill="{}">{{ $icon('plus') }}{{ __('panel.addon_add') }}</button>@endif</div>
    <p class="wp-about">{{ __('panel.addon_about') }}</p>
    @if ($addons->total() > 10 || $search !== '')
        <form class="wp-search wm-search ws-find" role="search">{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.addon_find') }}" aria-label="{{ __('panel.addon_find') }}"></form>
    @endif
    @if ($addons->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($search === '' ? 'panel.addon_none' : 'panel.approval_none_found') }}</p></section>
    @else
        <section class="wh-card ws-card">
            @foreach ($addons as $addon)
                <div class="ws-row"><p><b dir="auto">{{ $addon->name }}</b><small>{{ \App\CentralLogics\Helpers::format_currency($addon->price) }}@if ($category = $categories->firstWhere('id', $addon->addon_category_id)) · {{ $category->name }}@endif</small></p>
                    @if ($mayEdit)
                        <div class="wg-acts">
                            <button type="button" class="wp-link" data-open="addon" data-fill="{{ $fill($addon) }}" data-action="{{ route('vendor.addon.update', $addon->id) }}" data-title="{{ __('panel.addon_edit', ['name' => $addon->name]) }}">{{ __('panel.edit') }}</button>
                            <form action="{{ route('vendor.addon.delete', $addon->id) }}" data-send data-ask="{{ __('panel.addon_delete_ask', ['name' => $addon->name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                        </div>
                    @endif
                </div>
            @endforeach
            @include('vendor-views.money._pages', ['list' => $addons])
        </section>
    @endif

    <dialog class="wd-dialog wp-dialog wg-dialog" id="addon" aria-labelledby="addon-title">
        <form action="{{ route('vendor.addon.store') }}" data-send novalidate autocomplete="off">
            @csrf
            <header><h2 id="addon-title">{{ __('panel.addon_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('panel.add_name') }}</span><input name="name" maxlength="191" placeholder="{{ __('panel.addon_example') }}" dir="auto"></label>
            @foreach ($languages as $code)<label class="wm-field"><span>{{ __('panel.add_name_in', ['language' => $language($code)]) }}</span><input name="names[{{ $code }}]" maxlength="191" lang="{{ $code }}" dir="{{ $code === 'ar' ? 'rtl' : 'ltr' }}"></label>@endforeach
            <label class="wm-field"><span>{{ __('panel.add_price', ['symbol' => \App\CentralLogics\Helpers::currency_symbol()]) }}</span><input name="price" inputmode="decimal" maxlength="15"></label>
            @if ($categories->isNotEmpty())<label class="wm-field"><span>{{ __('panel.add_category') }}</span><select name="category_id"><option value="">{{ __('panel.add_choose') }}</option>@foreach ($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>@endif
            @if (count($taxes))<fieldset class="wm-fields"><legend>{{ __('panel.add_taxes') }}</legend>@foreach ($taxes as $tax)<label class="wg-check"><input type="checkbox" name="taxes[{{ $tax->id }}]" value="{{ $tax->id }}">{{ $tax->name }} ({{ (float) $tax->tax_rate }}%)</label>@endforeach</fieldset>@endif
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
