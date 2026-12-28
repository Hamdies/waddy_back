{{-- The ways stores and riders can receive their money (AD-4), with what each one asks for. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $set = route('admin.money.methods.set');
    $say = fn ($field) => ucfirst(str_replace('_', ' ', $field['input_name'] ?? ''));
@endphp
@section('title', __('admin.page_payout_methods'))
@include('admin-views.money._files')
@section('content')
    <div class="mo">
        <div class="ao-head"><h1>{{ __('admin.page_payout_methods') }}</h1><button type="button" class="wp-go mo-add" data-method="{}">{{ $icon('plus') }}{{ __('admin.method_add') }}</button></div>
        <div id="ao-list">
            @if ($methods->isEmpty())
                <section class="wh-card"><p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('admin.method_none') }}</p></section>
            @endif
            <ul class="wm-accounts">
                @foreach ($methods as $method)
                    <li class="wh-card" data-key="method-{{ $method->id }}">
                        <h2 dir="auto">{{ $method->method_name }} @if ($method->is_default)<em class="wm-state" data-state="paid">{{ __('admin.method_is_usual') }}</em>@elseif (!$method->is_active)<em class="wm-state">{{ __('admin.method_is_off') }}</em>@endif</h2>
                        <p class="mo-fields">{{ __('admin.method_asks') }} <b dir="auto">{{ collect($method->method_fields)->map($say)->implode(app()->getLocale() === 'ar' ? '، ' : ', ') }}</b></p>
                        <div class="wm-row">
                            <button type="button" class="wb-plain" data-method="{{ json_encode(['id' => $method->id, 'name' => $method->method_name, 'fields' => collect($method->method_fields)->map(fn ($field) => ['name' => $say($field), 'type' => $field['input_type'] ?? 'string', 'hint' => $field['placeholder'] ?? '', 'needed' => (bool) ($field['is_required'] ?? 0)])]) }}">{{ __('panel.edit') }}</button>
                            @unless ($method->is_default)
                                <button type="button" class="wb-plain" data-act="{{ $set }}" data-body='{"id":{{ $method->id }},"to":"usual"}'>{{ __('admin.method_make_usual') }}</button>
                                <button type="button" class="wb-plain" data-act="{{ $set }}" data-body='{"id":{{ $method->id }},"to":"{{ $method->is_active ? 'off' : 'on' }}"}'>{{ __($method->is_active ? 'admin.method_turn_off' : 'admin.method_turn_on') }}</button>
                                <button type="button" class="wp-link ao-red" data-act="{{ $set }}" data-ask="{{ __('admin.method_away_sure', ['name' => $method->method_name]) }}" data-body='{"id":{{ $method->id }},"to":"away"}'>{{ __('admin.method_delete') }}</button>
                            @endunless
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
    <dialog class="wd-dialog wp-dialog mo-dialog" id="mo-method" aria-labelledby="mo-method-name">
        <header><h2 id="mo-method-name" data-new="{{ __('admin.method_add') }}" data-old="{{ __('admin.method_edit') }}"></h2><button type="button" class="wp-x" data-shut aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
        <form id="mo-method-form" data-to="{{ route('admin.money.methods.save') }}">
            <input type="hidden" name="id">
            <label>{{ __('admin.method_name') }}<input name="name" maxlength="100" required autocomplete="off" placeholder="{{ __('admin.method_name_about') }}"></label>
            <h3>{{ __('admin.method_fields') }}</h3>
            <div id="mo-fields"></div>
            <button type="button" class="wb-plain" id="mo-more">{{ $icon('plus') }}{{ __('admin.method_field_add') }}</button>
            <p class="ao-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
        <template id="mo-field"><fieldset>
            <label>{{ __('admin.method_field') }}<input data-name="name" maxlength="60" required autocomplete="off"></label>
            <label>{{ __('admin.method_type') }}<select data-name="type">@foreach ($types as $type)<option value="{{ $type }}">{{ __("admin.type_$type") }}</option>@endforeach</select></label>
            <label class="mo-wide">{{ __('admin.method_hint') }}<input data-name="hint" maxlength="100" autocomplete="off"></label>
            <label class="mo-check"><input type="checkbox" data-name="needed" checked> {{ __('admin.method_needed') }}</label>
            <button type="button" class="wp-link ao-red" data-drop>{{ __('admin.method_field_drop') }}</button>
        </fieldset></template>
    </dialog>
@endsection
