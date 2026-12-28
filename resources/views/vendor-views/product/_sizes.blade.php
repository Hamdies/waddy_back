{{-- One set of sizes, and one question to the customer. --}}
<template id="pf-choice"><div class="pf-box" data-choice>
    <label class="wm-field"><span>{{ __('panel.form_choice_kind') }}</span><select data-kind>@foreach ($attributes as $attribute)<option value="{{ $attribute->id }}">{{ $attribute->name }}</option>@endforeach</select></label>
    <label class="wm-field"><span>{{ __('panel.form_choice_values') }}</span><span class="pf-words"><input maxlength="50" placeholder="{{ __('panel.form_choice_hint') }}" data-value></span></label>
    <button type="button" class="wp-x" data-remove aria-label="{{ __('panel.form_remove') }}">{{ $icon('close') }}</button>
</div></template>
<template id="pf-variants"><table><thead><tr><th>{{ __('panel.form_variant') }}</th><th>{{ __('panel.add_price', ['symbol' => $symbol]) }}</th>@if ($form->has('stock'))<th>{{ __('panel.add_stock') }}</th>@endif</tr></thead><tbody></tbody></table></template>
<template id="pf-variant"><tr><td></td><td><input inputmode="decimal" maxlength="15" data-price aria-label="{{ __('panel.add_price', ['symbol' => $symbol]) }}"></td>@if ($form->has('stock'))<td><input inputmode="numeric" maxlength="10" data-stock aria-label="{{ __('panel.add_stock') }}"></td>@endif</tr></template>
<template id="pf-word"><span class="pf-word"><button type="button" aria-label="{{ __('panel.form_remove') }}">{{ $icon('close') }}</button></span></template>
<template id="pf-option"><div class="pf-box" data-option>
    <label class="wm-field"><span>{{ __('panel.form_option_name') }}</span><input maxlength="191" placeholder="{{ __('panel.form_option_example') }}" data-title dir="auto"></label>
    <button type="button" class="wp-x" data-remove aria-label="{{ __('panel.form_remove') }}">{{ $icon('close') }}</button>
    <div class="pf-how">
        <label class="wm-field"><span>{{ __('panel.form_option_how') }}</span><select data-type><option value="single">{{ __('panel.form_option_one') }}</option><option value="multi">{{ __('panel.form_option_many') }}</option></select></label>
        <label class="wm-field" data-counts><span>{{ __('panel.form_option_least') }}</span><input inputmode="numeric" maxlength="3" data-min></label>
        <label class="wm-field" data-counts><span>{{ __('panel.form_option_most') }}</span><input inputmode="numeric" maxlength="3" placeholder="{{ __('panel.form_no_limit') }}" data-max></label>
    </div>
    <label class="wg-check"><input type="checkbox" data-required>{{ __('panel.form_option_must') }}</label>
    <div class="pf-values" data-values></div>
    <button type="button" class="wp-link" data-add-value>{{ __('panel.form_value_add') }}</button>
</div></template>
<template id="pf-value"><div class="pf-value"><label class="wm-field"><span>{{ __('panel.form_value') }}</span><input maxlength="191" data-label dir="auto"></label><label class="wm-field"><span>{{ __('panel.form_value_price', ['symbol' => $symbol]) }}</span><input inputmode="decimal" maxlength="12" placeholder="0" data-price></label><button type="button" class="wp-x" data-less aria-label="{{ __('panel.form_remove') }}">{{ $icon('close') }}</button></div></template>
