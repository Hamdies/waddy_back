{{-- How the race, the draw and the points of Waddy Spots work (AD-7). --}}
@extends('layouts.admin.next')
@php use App\Services\AdminPanel\SpotsDesk; @endphp
@section('title', __('admin.page_spots_rules'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_spots_rules') }}</h1><p class="al-about">{{ __('admin.sp_rules_about') }}</p></div></div>
        <form class="gr-rules" action="{{ route('admin.grow.spots.rules.save') }}" data-send novalidate>
            @csrf
            <fieldset>
                <div class="as-side">
                    <section class="wh-card"><label class="ws-row"><p><b>{{ __('admin.sp_open') }}</b><small>{{ __('admin.sp_open_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="open" value="1" @checked($rules['open'])><i></i></span></label></section>
                    <section class="wh-card"><h2>{{ __('admin.sp_rules_draw') }}</h2>
                        <label class="ws-row"><p><b>{{ __('admin.sp_rule_on') }}</b><small>{{ __('admin.sp_rule_on_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="prizeEnabled" value="1" @checked($rules['prizeEnabled'])><i></i></span></label>
                        <div class="wg-pair">@foreach (array_keys(SpotsDesk::RULES['draw']) as $key)<label class="wm-field"><span>{{ __("admin.sp_rule_$key") }}</span><input name="{{ $key }}" value="{{ (int) $rules[$key] }}" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"><small>{{ __("admin.sp_rule_{$key}_about") }}</small></label>@endforeach</div>
                    </section>
                    <section class="wh-card"><h2>{{ __('admin.sp_rules_race') }}</h2>
                        <div class="wg-pair">@foreach (array_keys(SpotsDesk::RULES['race']) as $key)<label class="wm-field"><span>{{ __("admin.sp_rule_$key") }}</span><input name="{{ $key }}" value="{{ (int) $rules[$key] }}" inputmode="numeric" maxlength="4" dir="ltr" autocomplete="off"><small>{{ __("admin.sp_rule_{$key}_about") }}</small></label>@endforeach</div>
                        <details class="wg-more"><summary>{{ __('admin.sp_rules_more') }}</summary><div class="wg-pair">@foreach (array_keys(SpotsDesk::RULES['more']) as $key)<label class="wm-field"><span>{{ __("admin.sp_rule_$key") }}</span><input name="{{ $key }}" value="{{ (int) $rules[$key] }}" inputmode="numeric" maxlength="4" dir="ltr" autocomplete="off"><small>{{ __("admin.sp_rule_{$key}_about") }}</small></label>@endforeach</div></details>
                    </section>
                </div>
                <div class="as-side">
                    <section class="wh-card"><h2>{{ __('admin.sp_rules_xp') }}</h2><p class="wg-small">{{ __('admin.sp_rules_xp_about') }}</p>
                        <div class="wg-pair">@foreach (array_keys(SpotsDesk::RULES['xp']) as $key)<label class="wm-field"><span>{{ __("admin.sp_rule_$key") }}</span><input name="{{ $key }}" value="{{ (int) $rules[$key] }}" inputmode="numeric" maxlength="4" dir="ltr" autocomplete="off"></label>@endforeach</div>
                    </section>
                    <p class="wp-wrong" role="alert" hidden></p><button class="wp-go">{{ __('panel.save') }}</button>
                </div>
            </fieldset>
        </form>
    </div>
@endsection
