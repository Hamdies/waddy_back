{{-- One product of the catalogue (AD-5): what every store shows, who sells it, and more stores that could. --}}
@extends('layouts.admin.next')
@php
    use App\CentralLogics\Helpers;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $new = !$product->exists;
    $title = $new ? __('admin.cat_new') : $product->called();
@endphp
@section('title', $title)
@include('admin-views.products._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">
@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head"><div><h1><bdi>{{ $title }}</bdi></h1>@if ($selling)<p class="al-about">{{ trans_choice('admin.cat_shared', $selling, ['count' => number_format($selling)]) }}</p>@endif</div>
            @unless ($new)<a class="wb-plain" href="{{ route('admin.item.catalog.merge-preview', $product->id) }}">{{ translate('messages.catalog_merge_duplicate') }}</a>@endunless</div>
        <form class="pf al-pf" action="{{ $new ? route('admin.item.catalog.store') : route('admin.item.catalog.update', $product->id) }}" data-send novalidate>
            @csrf
            <div class="pf-main">
                <section class="wh-card ws-card">
                    <h2>{{ translate('messages.catalog_content') }}</h2>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name[en]" value="{{ $words['name']['en'] }}" maxlength="191" dir="ltr" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name[ar]" value="{{ $words['name']['ar'] }}" maxlength="191" dir="rtl" autocomplete="off"></label>
                    </div>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.cat_about_en') }}</span><textarea name="description[en]" rows="4" maxlength="1000" dir="ltr">{{ $words['description']['en'] }}</textarea></label>
                        <label class="wm-field"><span>{{ __('admin.cat_about_ar') }}</span><textarea name="description[ar]" rows="4" maxlength="1000" dir="rtl">{{ $words['description']['ar'] }}</textarea></label>
                    </div>
                    <label class="wm-field"><span>{{ __('panel.add_category') }}</span><select name="category_id"><option value="">{{ __('admin.cat_category_pick') }}</option>
                        @foreach ($categories as $main)<optgroup label="{{ $main->name }}"><option value="{{ $main->id }}" @selected($product->category_id === $main->id)>{{ $main->name }}</option>@foreach ($main->childes as $sub)<option value="{{ $sub->id }}" @selected($product->category_id === $sub->id)>{{ $sub->name }}</option>@endforeach</optgroup>@endforeach
                    </select></label>
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('admin.cat_unit') }}</span><select name="unit_id"><option value="">{{ __('admin.cat_unit_none') }}</option>@foreach ($units as $unit)<option value="{{ $unit->id }}" @selected($product->unit_id === $unit->id)>{{ $unit->unit }}</option>@endforeach</select></label>
                        <label class="wm-field"><span>{{ __('panel.add_barcode') }}</span><input name="barcode" value="{{ $product->barcode }}" maxlength="32" dir="ltr" autocomplete="off"></label>
                    </div>
                    <label class="wg-check"><input type="checkbox" name="status" value="1" @checked($product->status)><span>{{ __('admin.cat_offered') }}</span></label>
                </section>
            </div>
            <div class="pf-side">
                <section class="wh-card ws-card">
                    <h2>{{ __('admin.cat_photos') }}</h2>
                    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('admin.cat_photo_main'), 'about' => '', 'ratio' => 1, 'clear' => true, 'pictureNow' => $product->image ? $product->image_full_url : null])
                    @if ($photos)
                        <div class="pf-pictures">@foreach ($photos as $photo)<label class="pf-shot al-shot"><img src="{{ Helpers::get_full_url('product', $photo['img'], $photo['storage'] ?? 'public') }}" alt=""><input type="checkbox" name="remove_images[]" value="{{ $photo['img'] }}"><span>{{ __('panel.delete') }}</span></label>@endforeach</div>
                        <p class="wg-small">{{ translate('messages.catalog_gallery_remove_hint') }}</p>
                    @endif
                    <div class="pf-pictures al-more">@foreach (range(1, 4) as $slot)@include('vendor-views.grow._picture', ['name' => 'images[]', 'label' => __('admin.cat_photo_more'), 'about' => '', 'ratio' => 1, 'clear' => true, 'pictureNow' => null])@endforeach</div>
                </section>
            </div>
            <footer class="pf-save"><p class="wp-wrong" role="alert" hidden></p><a class="wp-plain" href="{{ route('admin.item.catalog.index') }}">{{ __('panel.cancel') }}</a><button class="wp-go">{{ $new ? translate('messages.catalog_create_product') : ($selling ? translate('messages.catalog_save_all_stores') : __('panel.save')) }}</button></footer>
        </form>

        @unless ($new)
            <div class="ws-two al-after">
                <section class="wh-card ws-card">
                    <h2>{{ translate('messages.catalog_sold_at') }} ({{ number_format($listings->count()) }})</h2>
                    @forelse ($listings as $row)
                        <div class="ws-row"><p><b><a class="wm-a" href="{{ route('admin.products.open', $row->id) }}"><bdi>{{ $row->store_name }}</bdi></a></b><small>{{ __('panel.add_stock') }}: {{ number_format((int) $row->stock) }}@unless ($row->status) · {{ __('admin.item_is_off') }}@endunless</small></p>
                            <b><bdi>{{ Helpers::format_currency($row->price) }}</bdi></b></div>
                    @empty
                        <p class="wg-small">{{ translate('messages.catalog_no_listings') }}</p>
                    @endforelse
                </section>
                @if ($stores->isNotEmpty())
                    <section class="wh-card ws-card">
                        <h2>{{ translate('messages.catalog_add_to_stores') }}</h2><p class="wg-small">{{ __('admin.cat_add_about') }}</p>
                        <form action="{{ route('admin.item.catalog.add-to-stores', $product->id) }}" data-send novalidate>
                            @csrf
                            <div class="al-stores">@foreach ($stores as $store)
                                <div class="ws-row"><p><b><bdi>{{ $store->name }}</bdi></b></p>
                                    <label class="wm-field"><span>{{ translate('messages.price') }}</span><input name="stores[{{ $store->id }}][price]" inputmode="decimal" maxlength="12" autocomplete="off" aria-label="{{ translate('messages.price') }}: {{ $store->name }}"></label>
                                    <label class="wm-field"><span>{{ __('panel.add_stock') }}</span><input name="stores[{{ $store->id }}][stock]" inputmode="numeric" maxlength="9" autocomplete="off" aria-label="{{ __('panel.add_stock') }}: {{ $store->name }}"></label></div>
                            @endforeach</div>
                            <p class="wp-wrong" role="alert" hidden></p>
                            <button class="wp-go">{{ translate('messages.catalog_add_to_stores') }}</button>
                        </form>
                    </section>
                @endif
            </div>
        @endunless
    </div>
@endsection
