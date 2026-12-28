{{-- The full product form (RD-7): new, change, send again, or from the gallery. product-form.js. --}}
@extends(\App\Support\ActingStore::layout())

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $symbol = \App\CentralLogics\Helpers::currency_symbol();
    $language = fn ($code) => \Illuminate\Support\Facades\Lang::has("panel.language_$code") ? __("panel.language_$code") : \App\CentralLogics\Helpers::get_language_name($code);
    $side = fn ($code) => $code === 'ar' ? 'rtl' : 'ltr';
    $here = app()->getLocale();
    $wrong = fn ($field) => new \Illuminate\Support\HtmlString('<small class="wp-wrong" data-wrong="' . $field . '" hidden></small>');
    $number = fn ($value) => $value === null ? '' : rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $title = $new ? __($gallery ? 'panel.form_from_gallery' : 'panel.add_title') : __('panel.form_edit', ['name' => $start['name']]);
    $more = $start['tags'] || $start['max'] || $start['unit_id'] || $start['generic_name'] || $start['nutritions'] || $start['allergies'] || $start['condition_id'] || $start['brand_id'] || $start['taxes'];
@endphp

@section('title', $title)

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush
@push('scripts')
    <script type="application/json" id="pf-start">{!! json_encode([
        'choices' => $start['choices'], 'variants' => $start['variants'], 'options' => $start['options'], 'attributes' => $attributes->map(fn ($one) => ['id' => $one->id, 'name' => $one->name])->values(),
        'stock' => $form->has('stock'), 'pictures' => \App\Services\StoreProductForm::MAX_PICTURES, 'variantsMost' => \App\Services\StoreProductForm::MAX_VARIANTS, 'photoWrong' => __('panel.add_photo_wrong'), 'leave' => __('panel.form_leave'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
    <script src="{{ VendorDesign::asset('product-form.js') }}" defer></script>
@endpush

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head"><h1>{{ $title }}</h1></div>
    @if ($waiting && $product->is_rejected)
        <p class="pf-note" data-tone="bad"><b>{{ __('panel.approval_refused') }}</b>{{ $product->note ?: __('panel.approval_no_reason') }}</p>
    @elseif ($managed)
        <p class="pf-note"><b>{{ __('panel.form_managed') }}</b>{{ __('panel.form_managed_about') }}</p>
    @elseif ($approval)
        <p class="pf-note"><b>{{ __('panel.form_approval') }}</b>{{ __('panel.form_approval_about') }}</p>
    @endif

    <form class="pf" id="pf" action="{{ $action }}" novalidate autocomplete="off">
        @csrf
        @if ($gallery)<input type="hidden" name="gallery" value="{{ $product->id }}">@endif
        @if ($waiting)<input type="hidden" name="temp" value="1">@endif

        <div class="pf-main">
            <section class="wh-card ws-card">
                <h2>{{ __('panel.form_what') }}</h2>
                <fieldset class="pf-plain" @disabled($managed)>
                    <label class="wm-field"><span>{{ __('panel.add_name') }}</span><input name="name" value="{{ $start['name'] }}" maxlength="191" dir="auto">{{ $wrong('name') }}</label>
                    @foreach ($languages as $code)
                        <label class="wm-field"><span>{{ __('panel.add_name_in', ['language' => $language($code)]) }}</span><input name="names[{{ $code }}]" value="{{ $start['names'][$code] ?? '' }}" maxlength="191" lang="{{ $code }}" dir="{{ $side($code) }}">{{ $wrong("names.$code") }}</label>
                    @endforeach
                    <label class="wm-field"><span>{{ __('panel.add_category') }}</span>
                        <select name="category_id">
                            <option value="">{{ __('panel.add_choose') }}</option>
                            @php($listed = $categories->flatMap(fn ($one) => [$one['id'], ...array_column($one['subs'], 'id')]))
                            @if ($categoryNow && !$listed->contains($categoryNow->id))<option value="{{ $categoryNow->id }}" selected>{{ $categoryNow->name }}</option>@endif
                            @foreach ([1 => 'add_yours', 0 => 'add_others'] as $used => $label)
                                @if (($group = $categories->where('used', (bool) $used))->isNotEmpty())
                                    <optgroup label="{{ __($used && \App\Support\ActingStore::on() ? 'admin.items_categories' : "panel.$label") }}">
                                        @foreach ($group as $category)
                                            <option value="{{ $category['id'] }}" @selected($category['id'] === $start['category_id'])>{{ $category['name'] }}</option>
                                            @foreach ($category['subs'] as $sub)<option value="{{ $sub['id'] }}" @selected($sub['id'] === $start['category_id'])>{{ $category['name'] }} › {{ $sub['name'] }}</option>@endforeach
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>{{ $wrong('category_id') }}
                    </label>
                    <label class="wm-field"><span>{{ __('panel.add_description') }}</span><textarea name="description" rows="3" maxlength="1000" dir="auto">{{ $start['description'] }}</textarea>{{ $wrong('description') }}</label>
                    @foreach ($languages as $code)
                        <label class="wm-field"><span>{{ __('panel.form_description_in', ['language' => $language($code)]) }}</span><textarea name="descriptions[{{ $code }}]" rows="3" maxlength="1000" lang="{{ $code }}" dir="{{ $side($code) }}">{{ $start['descriptions'][$code] ?? '' }}</textarea>{{ $wrong("descriptions.$code") }}</label>
                    @endforeach
                </fieldset>
            </section>

            <section class="wh-card ws-card">
                <h2>{{ __('panel.form_price') }}</h2>
                <div class="pf-three">
                    <label class="wm-field" data-single><span>{{ __('panel.add_price', ['symbol' => $symbol]) }}</span><input name="price" value="{{ $number($start['price']) }}" inputmode="decimal" maxlength="15">{{ $wrong('price') }}</label>
                    @if ($form->has('stock'))
                        <label class="wm-field" data-single><span>{{ __('panel.add_stock') }}</span><input name="stock" value="{{ $start['stock'] }}" inputmode="numeric" maxlength="13">{{ $wrong('stock') }}</label>
                    @endif
                    <div class="wm-field"><label for="pf-discount">{{ __('panel.form_discount') }}</label>
                        <span class="pf-join"><input id="pf-discount" name="discount" value="{{ $number($start['discount']) }}" inputmode="decimal" maxlength="12">
                            <select name="discount_type" aria-label="{{ __('panel.form_discount_as') }}"><option value="percent" @selected($start['discount_type'] === 'percent')>%</option><option value="amount" @selected($start['discount_type'] === 'amount')>{{ $symbol }}</option></select></span>{{ $wrong('discount') }}
                    </div>
                </div>
                <p class="wg-small" data-pay hidden>{{ __('panel.form_pays') }} <b></b></p>
                <p class="wg-small" data-with-choices hidden>{{ __('panel.form_price_choices') }}</p>
            </section>

            @include('vendor-views.product._questions')

            @if ($addons->isNotEmpty())
                <section class="wh-card ws-card">
                    <div><h2>{{ __('panel.form_addons') }}</h2><p class="wg-small">{{ __('panel.form_addons_about') }}</p></div>
                    <div class="ws-copy">
                        @foreach ($addons as $addon)<label><input type="checkbox" name="addons[]" value="{{ $addon->id }}" @checked(in_array($addon->id, $start['addons'], true))><span>{{ $addon->name }} · {{ \App\CentralLogics\Helpers::format_currency($addon->price) }}</span></label>@endforeach
                    </div>
                </section>
            @endif
        </div>

        <div class="pf-side">
            <section class="wh-card ws-card">
                <h2>{{ __('panel.form_photos') }}</h2>
                @if ($managed)
                    <div class="pf-pictures">@foreach (array_filter([$start['image'], ...array_column($start['images'], 'url')]) as $url)<span class="pf-shot"><img src="{{ $url }}" alt="" loading="lazy"></span>@endforeach</div>
                @else
                    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.form_photo_main'), 'about' => __('panel.form_photo_about'), 'ratio' => '1', 'pictureNow' => $start['image']])
                    {{ $wrong('image') }}
                    <div class="pf-pictures" data-pictures>
                        @foreach ($start['images'] as $picture)
                            <span class="pf-shot" data-name="{{ $picture['name'] }}"><img src="{{ $picture['url'] }}" alt="" loading="lazy"><button type="button" class="wp-x" data-drop aria-label="{{ __('panel.form_photo_remove') }}">{{ $icon('close') }}</button></span>
                        @endforeach
                        <label class="pf-shot pf-new"><input type="file" accept="image/jpeg,image/png,image/webp" multiple data-more-pictures aria-label="{{ __('panel.form_photos_more') }}">{{ $icon('plus') }}</label>
                    </div>
                    {{ $wrong('item_images') }}
                @endif
            </section>

            <section class="wh-card ws-card">
                <h2>{{ __('panel.form_more') }}</h2>
                <label class="wm-field"><span>{{ __('panel.add_barcode') }}</span><input name="barcode" value="{{ $start['barcode'] }}" inputmode="numeric" maxlength="32">{{ $wrong('barcode') }}</label>
                @if ($units->isNotEmpty())
                    <label class="wm-field"><span>{{ __('panel.add_unit') }}</span><select name="unit_id"><option value="">{{ __('panel.add_unit_none') }}</option>@foreach ($units as $unit)<option value="{{ $unit->id }}" @selected($unit->id === $start['unit_id'])>{{ $unit->unit }}</option>@endforeach</select></label>
                @endif
                <label class="wm-field"><span>{{ __('panel.add_max') }}</span><input name="max" value="{{ $start['max'] }}" inputmode="numeric" maxlength="6" placeholder="{{ __('panel.form_no_limit') }}">{{ $wrong('max') }}</label>
                @if ($form->has('item_available_time'))
                    <div class="wg-pair">
                        <label class="wm-field"><span>{{ __('panel.add_from') }}</span><input type="time" name="from" value="{{ $start['from'] }}"></label>
                        <label class="wm-field"><span>{{ __('panel.add_to') }}</span><input type="time" name="to" value="{{ $start['to'] }}"></label>
                    </div>{{ $wrong('to') }}
                @endif
                @if ($brands->isNotEmpty())
                    <label class="wm-field"><span>{{ __('panel.form_brand') }}</span><select name="brand_id"><option value="">{{ __('panel.add_unit_none') }}</option>@foreach ($brands as $brand)<option value="{{ $brand->id }}" @selected($brand->id == $start['brand_id'])>{{ $brand->name }}</option>@endforeach</select></label>
                @endif
                @if ($conditions->isNotEmpty())
                    <label class="wm-field"><span>{{ __('panel.form_condition') }}</span><select name="condition_id"><option value="">{{ __('panel.add_unit_none') }}</option>@foreach ($conditions as $condition)<option value="{{ $condition->id }}" @selected($condition->id == $start['condition_id'])>{{ $condition->name }}</option>@endforeach</select></label>
                @endif
                @if ($form->has('generic_name'))
                    <label class="wm-field"><span>{{ __('panel.form_generic') }}</span><input name="generic_name" value="{{ $start['generic_name'] }}" maxlength="191" list="pf-generic"></label>
                    <datalist id="pf-generic">@foreach ($known['generic_name'] as $word)<option value="{{ $word }}">@endforeach</datalist>
                @endif
                @foreach (array_filter(['tags' => true, 'nutritions' => $form->has('nutrition'), 'allergies' => $form->has('allergy')]) as $list => $shown)
                    <div class="wm-field" data-words="{{ $list }}"><label for="pf-{{ $list }}">{{ __("panel.form_$list") }}</label>
                        <span class="pf-words">@foreach ($start[$list] as $word)<span class="pf-word">{{ $word }}<input type="hidden" name="{{ $list }}[]" value="{{ $word }}"><button type="button" aria-label="{{ __('panel.form_word_remove', ['word' => $word]) }}">{{ $icon('close') }}</button></span>@endforeach<input id="pf-{{ $list }}" maxlength="100" placeholder="{{ __('panel.form_words_hint') }}" @if (!empty($known[$list])) list="pf-known-{{ $list }}" @endif></span>
                        @if (!empty($known[$list]))<datalist id="pf-known-{{ $list }}">@foreach ($known[$list] as $word)<option value="{{ $word }}">@endforeach</datalist>@endif
                    </div>
                @endforeach
                @if (count($taxes))
                    <fieldset class="pf-plain"><legend>{{ __('panel.add_taxes') }}</legend>@foreach ($taxes as $tax)<label class="wg-check"><input type="checkbox" name="taxes[]" value="{{ $tax->id }}" @checked(in_array((int) $tax->id, $start['taxes'], true))>{{ $tax->name }} ({{ (float) $tax->tax_rate }}%)</label>@endforeach</fieldset>
                @endif
                @if (($veg = $form->has('veg_non_veg') && config('toggle_veg_non_veg')) || $form->ticks())
                    <div class="pf-ticks">
                        @if ($veg)<label class="wg-check"><input type="checkbox" name="veg" value="1" @checked($start['veg'])>{{ __('panel.add_veg') }}</label>@endif
                        @foreach ($form->ticks() as $tick)<label class="wg-check"><input type="checkbox" name="{{ $tick }}" value="1" @checked($start[$tick])>{{ __("panel.form_$tick") }}</label>@endforeach
                    </div>
                @endif
            </section>
        </div>

        <footer class="pf-save"><p class="wp-wrong" data-wrong="refused" role="alert" hidden></p><a class="wp-plain" href="{{ $new ? \App\Support\ActingStore::route('list') : ($waiting ? \App\Support\ActingStore::route('pending_item_list') : \App\Support\ActingStore::route('view', $product->id)) }}">{{ __('panel.cancel') }}</a><button class="wp-go">{{ __($approval ? 'panel.form_send' : 'panel.save') }}</button></footer>
    </form>

    @include('vendor-views.product._sizes')
@endsection
