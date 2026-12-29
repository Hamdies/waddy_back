{{-- How much XP customers collect, and for what (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $field = fn (string $key, string $mode = 'numeric') => ['key' => $key, 'mode' => $mode];
@endphp
@section('title', __('admin.page_xp_settings'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_xp_settings') }}</h1><p class="al-about">{{ __('admin.xp_rules_about') }}</p></div></div>
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.xp_zone_only') }}</p>@endunless
        <form class="gr-rules" action="{{ route('admin.grow.xp.rules.save') }}" data-send data-example novalidate>
            @csrf
            <fieldset @disabled(!$may)>
                <div class="as-side">
                    <section class="wh-card"><label class="ws-row"><p><b>{{ __('admin.xp_rule_on') }}</b><small>{{ __('admin.xp_rule_on_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="on" value="1" @checked($rules['on'])><i></i></span></label></section>
                    <section class="wh-card"><h2>{{ __('admin.xp_rules_orders') }}</h2>
                        <div class="wg-pair">@foreach ([$field('xp_per_order'), $field('xp_per_currency_unit', 'decimal'), $field('multiplier_food', 'decimal'), $field('multiplier_grocery', 'decimal')] as $one)
                            <label class="wm-field"><span>{{ __("admin.xp_rule_$one[key]") }}</span><input name="{{ $one['key'] }}" value="{{ $rules[$one['key']] }}" inputmode="{{ $one['mode'] }}" maxlength="8" dir="ltr" autocomplete="off"></label>
                        @endforeach</div>
                        <p class="wg-small">{{ __('admin.xp_rules_times_about') }}</p>
                    </section>
                    <section class="wh-card"><h2>{{ __('admin.xp_rules_else') }}</h2>
                        <div class="wg-pair">@foreach (['xp_per_review', 'streak_bonus_xp', 'xp_signup_bonus', 'xp_referral_bonus'] as $key)
                            <label class="wm-field"><span>{{ __("admin.xp_rule_$key") }}</span><input name="{{ $key }}" value="{{ $rules[$key] }}" inputmode="numeric" maxlength="4" dir="ltr" autocomplete="off"><small>{{ __("admin.xp_rule_{$key}_about") }}</small></label>
                        @endforeach</div>
                    </section>
                </div>
                <div class="as-side">
                    <section class="wh-card wh-today gr-sum" data-day="{{ __('admin.xp_sum') }}"><h2>{{ __('admin.xp_example', ['amount' => \App\Services\StoreOrderBoard::money(200)]) }}</h2>
                        <dl><div><dt>{{ __('admin.kind_food') }}</dt><dd data-sum="multiplier_food">–</dd></div><div><dt>{{ __('admin.xp_grocery_pets') }}</dt><dd data-sum="multiplier_grocery">–</dd></div></dl><small>{{ __('admin.xp_example_about') }}</small></section>
                    <section class="wh-card"><label class="ws-row"><p><b>{{ __('admin.xp_happy') }}</b><small>{{ __('admin.xp_happy_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="happy" value="1" @checked($rules['happy'])><i></i></span></label>
                        <div class="gr-happy" @if (!$rules['happy']) hidden @endif>
                            <label class="wm-field"><span>{{ __('admin.xp_happy_times') }}</span><input name="times" value="{{ $rules['times'] }}" inputmode="decimal" maxlength="4" dir="ltr" autocomplete="off"></label>
                            <div class="wg-pair"><label class="wm-field"><span>{{ __('admin.xp_happy_day') }}</span><input type="date" name="end_day" value="{{ $rules['ends']?->isFuture() ? $rules['ends']->toDateString() : '' }}" min="{{ now()->toDateString() }}"></label>
                                <label class="wm-field"><span>{{ __('admin.sale_until_time') }}</span><input type="time" name="end_time" value="{{ $rules['ends']?->isFuture() ? $rules['ends']->format('H:i') : '' }}"></label></div>
                            <p class="wg-small">{{ __('admin.xp_happy_empty') }}</p>
                        </div>
                    </section>
                    @if ($may)<p class="wp-wrong" role="alert" hidden></p><button class="wp-go">{{ __('panel.save') }}</button>@endif
                </div>
            </fieldset>
        </form>
    </div>
@endsection
