{{-- One zone: its border, how people pay, what delivery costs, and when it costs more (AD-8). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\FeeRises;
    use App\Services\AdminPanel\ZoneDesk;
    use App\Support\AppClock;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $name = $zone->exists ? ZoneDesk::name($zone) : __('admin.zn_add');
    $number = fn ($value) => $value === null || $value === '' ? '' : (string) (float) $value;
    $tone = ['now' => 'paid', 'on' => 'paid', 'off' => 'quiet', 'over' => 'quiet'];
    $paid = $has->reject(fn ($kind) => in_array($kind->module_type, ZoneDesk::NO_FEES, true));
    $opens = fn ($fill) => json_encode(['zone' => $name, 'has' => $paid->pluck('id')->values()] + $fill);
@endphp
@section('title', $name)
@include('admin-views.zones._files')
@section('content')
    <div class="mo as pe gr st zn">
        <a class="wp-link gr-back" href="{{ route('admin.zones.index') }}">{{ __('admin.page_zones') }}</a>
        <div class="ao-head"><div><h1 dir="auto">{{ $name }}</h1>@if ($zone->exists)<p class="gr-tags"><span class="wm-state" data-state="{{ $zone->status ? 'paid' : 'quiet' }}">{{ __($zone->status ? 'admin.zn_is_open' : 'admin.zn_is_closed') }}</span></p>@else<p class="al-about">{{ __('admin.zn_new_about') }}</p>@endif</div>
            @if ($zone->exists)<div class="wg-acts">
                <form action="{{ route('admin.zones.turn', $zone->id) }}" data-send data-ask="{{ __($zone->status ? 'admin.zn_close_ask' : 'admin.zn_open_ask', ['name' => $name]) }}">@csrf<input type="hidden" name="status" value="{{ $zone->status ? 0 : 1 }}"><button class="wb-plain">{{ __($zone->status ? 'admin.zn_close_in' : 'admin.zn_open_in', ['name' => $name]) }}</button></form>
                <form action="{{ route('admin.zones.drop', $zone->id) }}" data-send data-ask="{{ __('admin.word_delete_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
            </div>@endif</div>
        @if ($outside)<p class="ao-tip">{{ trans_choice('admin.zn_outside', $outside, ['count' => $outside]) }}</p>@endif
        @if ($zone->exists)<section class="wh-card" id="rises">
            <div class="wg-top"><div><h2>{{ __('admin.zn_rises') }}</h2><p>{{ __('admin.zn_rises_about') }}</p></div>@if ($paid->isNotEmpty())<button type="button" class="wb-plain" data-rise="{{ $opens(['url' => route('admin.zones.rise', $zone->id), 'fill' => ['when' => 'weekly']]) }}">{{ $icon('plus') }}{{ __('admin.zn_rise_new') }}</button>@endif</div>
            @if ($rises->isNotEmpty())<ul class="gr-prizes zn-rises">@foreach ($rises as $rise)
                @php $state = FeeRises::state($rise); $called = FeeRises::name($rise); @endphp
                <li><div><b><bdi>{{ $called }}</bdi> <bdi dir="ltr">{{ FeeRises::price($rise) }}</bdi></b> <span class="wm-state" data-state="{{ $tone[$state] }}">{{ __("admin.zn_state_$state") }}</span>
                    <small>{{ FeeRises::when($rise) }}</small><small><bdi>{{ $has->only(FeeRises::kinds($rise))->pluck('module_name')->implode(app()->getLocale() === 'ar' ? '، ' : ', ') }}</bdi></small></div>
                    <div class="wg-acts">@if ($state !== 'over')@include('vendor-views.grow._switch', ['url' => route('admin.zones.rise.turn', [$zone->id, $rise->id]), 'on' => $rise->status, 'label' => __('admin.camp_switch', ['name' => $called])])
                        @if ($rise->duration_type !== 'custom')<button type="button" class="wp-link" data-rise="{{ $opens(['url' => route('admin.zones.rise.save', [$zone->id, $rise->id]), 'old' => true, 'fill' => FeeRises::fill($rise)]) }}" aria-label="{{ __('admin.word_edit', ['name' => $called]) }}">{{ __('panel.edit') }}</button>@endif @endif
                        <form action="{{ route('admin.zones.rise.drop', [$zone->id, $rise->id]) }}" data-send data-ask="{{ __('admin.word_delete_ask', ['name' => $called]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad" aria-label="{{ __('admin.word_delete', ['name' => $called]) }}">{{ __('panel.delete') }}</button></form></div></li>
            @endforeach</ul>@else<p class="wg-small">{{ __('admin.zn_rises_none') }}</p>@endif
        </section>@endif
        <form class="st-form zn-form" action="{{ $zone->exists ? route('admin.zones.save', $zone->id) : route('admin.zones.store') }}" data-send data-edit novalidate>
            @csrf
            <section class="wh-card" id="area"><h2>{{ __('admin.zn_area') }}</h2><p class="wg-small">{{ __('admin.zn_area_about') }}</p>
                <div class="zn-map" id="zn-draw"></div>
                <div class="zn-tools"><span data-corners data-one="{{ __('admin.zn_corners', ['count' => ':count']) }}" role="status"></span><button type="button" class="wp-link" data-undo disabled>{{ __('admin.zn_undo') }}</button><button type="button" class="wp-link wp-bad" data-clear>{{ __('admin.zn_clear') }}</button></div>
                <input type="hidden" name="area" value="{{ json_encode($corners) }}">
                <details class="wg-more"><summary>{{ __('admin.zn_numbers') }}</summary><label class="wm-field"><span>{{ __('admin.zn_numbers_about') }}</span><textarea data-numbers rows="6" dir="ltr" spellcheck="false">{{ implode("\n", array_map(fn ($corner) => implode(', ', $corner), $corners)) }}</textarea></label></details>
            </section>
            <section class="wh-card"><h2>{{ __('admin.zn_names') }}</h2><p class="wg-small">{{ __('admin.zn_names_about') }}</p>
                <div class="st-fields">@foreach (['name_en' => 'ltr', 'name_ar' => 'rtl', 'shown_en' => 'ltr', 'shown_ar' => 'rtl'] as $field => $way)
                    <label class="wm-field"><span>{{ __("admin.zn_$field") }}</span><input name="{{ $field }}" value="{{ $texts[$field] }}" maxlength="150" dir="{{ $way }}" @if ($way === 'rtl') lang="ar" @endif autocomplete="off"></label>@endforeach</div>
            </section>
            <section class="wh-card"><h2>{{ __('admin.zn_pay') }}</h2>@foreach (ZoneDesk::PAYMENTS as $way)
                <label class="ws-row"><p><b>{{ __("admin.zn_$way") }}</b>@unless ($open[$way])<small class="wp-bad">{{ __('admin.zn_pay_off') }}</small>@endunless</p><span class="wp-switch"><input type="checkbox" role="switch" name="{{ $way }}" value="1" @checked($zone->$way)><i></i></span></label>@endforeach
            </section>
            <section class="wh-card" id="kinds"><h2>{{ __('admin.zn_kinds') }}</h2><p class="wg-small">{{ __('admin.zn_kinds_about') }}</p>
                @foreach ($kinds as $kind)
                    @php $kept = $has->get($kind->id)?->pivot; $free = in_array($kind->module_type, ZoneDesk::NO_FEES, true); $at = "kinds[$kind->id]"; $fixed = $kept?->delivery_charge_type === 'fixed'; $many = $stores[$kind->id] ?? 0; @endphp
                    <div class="zn-kind">
                        <label class="ws-row"><p><b dir="auto">{{ $kind->module_name }}</b><small>{{ $free ? __('admin.zn_kind_free') : trans_choice('admin.zn_kind_stores', $many, ['count' => $many]) }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="{{ $at }}[on]" value="1" @checked($kept)><i></i></span></label>
                        @unless ($free)<fieldset class="zn-part" data-when="{{ $at }}[on] 1">
                            <div class="wg-seg" role="group" aria-label="{{ __('admin.zn_fees') }}">@foreach (['fixed', 'distance'] as $type)<label><input type="radio" name="{{ $at }}[type]" value="{{ $type }}" @checked($fixed === ($type === 'fixed'))><span>{{ __("admin.zn_by_$type") }}</span></label>@endforeach</div>
                            <div class="zn-money">
                                <fieldset data-when="{{ $at }}[type] fixed"><label class="wm-field"><span>{{ __('admin.zn_fee') }}</span><input name="{{ $at }}[fixed]" value="{{ $number($kept?->fixed_shipping_charge) }}" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label></fieldset>
                                @foreach (['least' => 'minimum_shipping_charge', 'km' => 'per_km_shipping_charge', 'most' => 'maximum_shipping_charge'] as $part => $column)
                                    <fieldset data-when="{{ $at }}[type] distance"><label class="wm-field"><span>{{ __("admin.zn_$part") }}@if ($part === 'most') <small>{{ __('panel.optional') }}</small>@endif</span><input name="{{ $at }}[{{ $part }}]" value="{{ $part === 'most' && !(float) $kept?->$column ? '' : $number($kept?->$column) }}" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label></fieldset>@endforeach
                                <label class="wm-field"><span>{{ __('admin.zn_cash') }} <small>{{ __('panel.optional') }}</small></span><input name="{{ $at }}[cash]" value="{{ (float) $kept?->maximum_cod_order_amount ? $number($kept->maximum_cod_order_amount) : '' }}" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                            </div>
                        </fieldset>@endunless
                    </div>
                @endforeach
            </section>
            @if ($freelance)<section class="wh-card"><h2>{{ __('admin.zn_mode') }}</h2>@foreach (ZoneDesk::MODES as $one)<label class="ws-row"><p><b>{{ __("admin.zn_mode_$one") }}</b><small>{{ __("admin.zn_mode_{$one}_about") }}</small></p><input type="radio" class="zn-radio" name="mode" value="{{ $one }}" @checked($one === $mode)></label>@endforeach</section>@endif
            <div class="wh-card st-save"><p class="wp-wrong" role="alert" hidden></p><button class="wp-go" disabled>{{ __('panel.save') }}</button></div>
        </form>
        @if ($history->isNotEmpty())<section class="wh-card st-changes"><details class="wg-more"><summary><span><b>{{ __('admin.st_changes') }}</b><small>{{ __('admin.st_changes_last', ['name' => $history[0]->who ?: __('admin.st_nobody'), 'when' => $history[0]->at->locale(app()->getLocale())->diffForHumans()]) }}</small></span></summary>
            <ul class="gr-prizes">@foreach ($history as $one)<li><div>@if ($one->old)<small><bdi>{{ $one->old }}</bdi></small>@endif<b><bdi>{{ $one->new ?: __('admin.method_away') }}</bdi></b></div>
                <small><bdi>{{ $one->who ?: __('admin.st_nobody') }}</bdi> · <time dir="auto">{{ $one->at->copy()->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') }}</time></small></li>@endforeach</ul>
        </details></section>@endif
    </div>
    @if ($zone->exists)@include('admin-views.zones._rise', ['kinds' => $paid])@endif
@endsection
