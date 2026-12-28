{{-- The short add form, at the side of the list. product-add.js. --}}
@php
    $name = fn ($code) => \Illuminate\Support\Facades\Lang::has("panel.language_$code") ? __("panel.language_$code") : \App\CentralLogics\Helpers::get_language_name($code);
    $wrong = fn ($field) => new \Illuminate\Support\HtmlString('<small class="wp-wrong" data-wrong="' . $field . '" id="wp-wrong-' . $field . '" hidden></small>');
@endphp
<dialog class="wp-side" id="wp-add" aria-labelledby="wp-add-title">
    <form id="wp-add-form" novalidate>
        <header><h2 id="wp-add-title">{{ __('panel.add_title') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>

        <div class="wp-scan" data-scan>
            <label>{{ $icon('barcode') }}<span class="wp-said">{{ __('panel.add_barcode') }}</span><input type="text" name="barcode" inputmode="numeric" maxlength="32" autocomplete="off" placeholder="{{ __('panel.add_barcode_hint') }}"></label>
            <p data-scan-said role="status">{{ __('panel.add_barcode_about') }}</p>
            <button type="button" class="wp-link" data-show-mine hidden>{{ __('panel.add_show_it') }}</button>
            {{ $wrong('barcode') }}
        </div>

        <div class="wp-known" data-known hidden>
            <img alt="" width="64" height="64"><div><b></b><small>{{ __('panel.add_known') }}</small></div>
            <button type="button" class="wp-link" data-unknown>{{ __('panel.add_known_other') }}</button>
        </div>

        <div data-own>
            <label class="wp-file" data-file>
                <input type="file" accept="image/*" id="wp-file">
                <img alt="" hidden><i>{{ $icon('camera') }}</i><span>{{ __('panel.add_photo_do') }}</span>
            </label>
            {{ $wrong('image') }}
            <label class="wp-label">{{ __('panel.add_name') }}<input type="text" name="name" maxlength="191" autocomplete="off"></label>
            {{ $wrong('name') }}
            <div class="wp-suggest" data-suggest hidden><small>{{ __('panel.add_suggest') }}</small><div></div></div>
            <label class="wp-label">{{ __('panel.add_category') }}
                <select name="category_id">
                    <option value="">{{ __('panel.add_choose') }}</option>
                    @foreach ([true => 'add_yours', false => 'add_others'] as $used => $label)
                        @if (($group = $categories->where('used', (bool) $used))->isNotEmpty())
                            <optgroup label="{{ __($used && \App\Support\ActingStore::on() ? 'admin.items_categories' : "panel.$label") }}">
                                @foreach ($group as $category)
                                    <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                                    @foreach ($category['subs'] as $sub)
                                        <option value="{{ $sub['id'] }}">{{ $category['name'] }} › {{ $sub['name'] }}</option>
                                    @endforeach
                                @endforeach
                            </optgroup>
                        @endif
                    @endforeach
                </select>
            </label>
            {{ $wrong('category_id') }}
        </div>

        <div class="wp-two">
            <div><label class="wp-label">{{ __('panel.add_price', ['symbol' => $symbol]) }}<input type="text" name="price" inputmode="decimal" maxlength="15" autocomplete="off"></label>{{ $wrong('price') }}</div>
            @if ($showStock)
                <div data-has-stock><label class="wp-label">{{ __('panel.add_stock') }}<input type="text" name="stock" inputmode="numeric" maxlength="13" autocomplete="off"></label>{{ $wrong('stock') }}</div>
            @endif
        </div>
        <p class="wp-about" data-choices-note hidden>{{ __('panel.add_choices_note') }}</p>
        @if ($type === 'pharmacy')
            <label class="wp-tick" data-own><input type="checkbox" name="prescription" value="1">{{ __('panel.add_prescription') }}</label>
        @endif

        <details data-more-details>
            <summary>{{ $icon('down') }}{{ __('panel.add_more') }}</summary>
            <div data-own>
                @foreach ($languages as $code)
                    <label class="wp-label">{{ __('panel.add_name_in', ['language' => $name($code)]) }}<input type="text" name="names[{{ $code }}]" maxlength="191" autocomplete="off" lang="{{ $code }}" dir="auto"></label>
                @endforeach
                <label class="wp-label">{{ __('panel.add_description') }}<textarea name="description" rows="3" maxlength="1000"></textarea></label>
                {{ $wrong('description') }}
            </div>
            <div class="wp-two">
                <div><label class="wp-label">{{ __('panel.add_discount') }}<input type="text" name="discount" inputmode="decimal" maxlength="5" autocomplete="off"></label>{{ $wrong('discount') }}</div>
                <div data-own><label class="wp-label">{{ __('panel.add_max') }}<input type="text" name="max" inputmode="numeric" maxlength="6" autocomplete="off"></label>{{ $wrong('max') }}</div>
            </div>
            <div data-own>
                @if ($units->isNotEmpty())
                    <label class="wp-label">{{ __('panel.add_unit') }}
                        <select name="unit_id"><option value="">{{ __('panel.add_unit_none') }}</option>@foreach ($units as $unit)<option value="{{ $unit->id }}">{{ $unit->unit }}</option>@endforeach</select>
                    </label>
                @endif
                @if (config("module.$type.item_available_time"))
                    <div class="wp-two">
                        <div><label class="wp-label">{{ __('panel.add_from') }}<input type="time" name="from" value="00:00"></label></div>
                        <div><label class="wp-label">{{ __('panel.add_to') }}<input type="time" name="to" value="23:59"></label>{{ $wrong('to') }}</div>
                    </div>
                @endif
                @if ($showVeg)
                    <label class="wp-tick"><input type="checkbox" name="veg" value="1">{{ __('panel.add_veg') }}</label>
                @endif
                @if (count($taxes))
                    <fieldset><legend>{{ __('panel.add_taxes') }}</legend><input type="hidden" name="has_taxes" value="1">
                        @foreach ($taxes as $tax)
                            <label class="wp-tick"><input type="checkbox" name="taxes[]" value="{{ $tax->id }}">{{ $tax->name }} ({{ (float) $tax->tax_rate }}%)</label>
                        @endforeach
                    </fieldset>
                @endif
                <a class="wp-link" href="{{ \App\Support\ActingStore::route('add-new') }}">{{ __('panel.add_long') }}</a>
            </div>
        </details>

        <footer>
            <p class="wp-wrong" data-wrong="refused" role="alert" hidden></p>
            <button type="button" class="wp-plain" data-next>{{ __('panel.add_save_next') }}</button>
            <button class="wp-go">{{ __('panel.add_save') }}</button>
        </footer>
    </form>
</dialog>
