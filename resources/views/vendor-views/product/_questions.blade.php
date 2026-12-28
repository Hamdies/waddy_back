{{-- Questions to the customer in food stores, sizes and colours in others. Drawn by product-form.js from the templates in _sizes. --}}
@if ($type === 'food')
    <section class="wh-card ws-card" id="options">
        <div><h2>{{ __('panel.form_options') }}</h2><p class="wg-small">{{ __('panel.form_options_about') }}</p></div>
        <div class="pf-list" data-options></div>
        {{ $wrong('options') }}
        <button type="button" class="wp-plain" data-add-option>{{ $icon('plus') }}{{ __('panel.form_option_add') }}</button>
    </section>
@else
    <section class="wh-card ws-card" id="choices">
        <div><h2>{{ __('panel.form_choices') }}</h2><p class="wg-small">{{ __('panel.form_choices_about') }}</p></div>
        <div class="pf-list" data-choices></div>
        {{ $wrong('choices') }}
        <button type="button" class="wp-plain" data-add-choice>{{ $icon('plus') }}{{ __('panel.form_choice_add') }}</button>
        <div class="pf-variants" data-variants hidden></div>
    </section>
@endif
