{{-- Orders and delivery (RD-6): switches save at once, every number is a small form of its own. --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreSettings;
    $number = fn ($value) => $value > 0 ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '';
    $money = fn ($words) => __('panel.money_in', ['name' => __("panel.$words")]);
    [$fast, $slow, $unit] = StoreSettings::deliveryTime($store);
    $state = fn ($switch) => (bool) ($config && in_array($switch, ['halal_tag_status', 'extra_packaging_status'], true) ? $config->$switch : $store->$switch);
@endphp

@section('title', __('panel.settings'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.settings') }}</h1></div>

    <div class="ws-two">
        @foreach (array_intersect_key($switches, ['ways' => 1, 'food' => 1]) as $group => $names)
            <section class="wh-card ws-card">
                <h2>{{ __("panel.group_$group") }}</h2>
                @foreach ($names as $switch)
                    @include('vendor-views.store._row', ['on' => $state($switch)])
                @endforeach
            </section>
        @endforeach
    </div>

    <div class="ws-grid">
        @foreach ($parts as $part)
            <form class="wh-card ws-card" id="{{ $part }}" action="{{ route('vendor.business-settings.update-setup', $store->id) }}" data-send data-edit novalidate>
                @csrf
                <input type="hidden" name="part" value="{{ $part }}">
                <div><h2>{{ __("panel.$part") }}</h2><p class="wg-small">{{ __("panel.{$part}_about") }}</p></div>
                @if ($part === 'min_order')
                    <label class="wm-field"><span>{{ $money('min_order') }}</span><input name="minimum_order" value="{{ $number($store->minimum_order) }}" placeholder="0" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                @elseif ($part === 'delivery_time')
                    <div class="ws-three">
                        <label class="wm-field"><span>{{ __('panel.time_from') }}</span><input name="from" value="{{ $fast }}" placeholder="30" inputmode="numeric" autocomplete="off" maxlength="3" dir="ltr"></label>
                        <label class="wm-field"><span>{{ __('panel.time_to') }}</span><input name="to" value="{{ $slow }}" placeholder="45" inputmode="numeric" autocomplete="off" maxlength="3" dir="ltr"></label>
                        <label class="wm-field"><span>{{ __('panel.unit') }}</span><select name="unit">@foreach (['min', 'hours', 'days'] as $word)<option value="{{ $word }}" @selected($word === $unit)>{{ __("panel.unit_$word") }}</option>@endforeach</select></label>
                    </div>
                @elseif ($part === 'prepare_first')
                    <label class="wm-field"><span>{{ __('panel.minutes_ahead') }}</span><input name="order_place_to_schedule_interval" value="{{ $number($store->order_place_to_schedule_interval) }}" placeholder="0" inputmode="numeric" autocomplete="off" maxlength="5" dir="ltr"></label>
                @elseif ($part === 'charges')
                    @foreach ($switches['charges'] ?? [] as $switch)
                        @include('vendor-views.store._row', ['on' => $state($switch)])
                    @endforeach
                    <div class="ws-three">
                        @foreach (['charge_least' => 'minimum_shipping_charge', 'charge_km' => 'per_km_shipping_charge', 'charge_most' => 'maximum_shipping_charge'] as $word => $name)
                            <label class="wm-field"><span>{{ $money($word) }}</span><input name="{{ $name }}" value="{{ $number($store->$name) }}" placeholder="0" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                        @endforeach
                    </div>
                @elseif ($part === 'packaging')
                    @foreach ($switches['packaging'] ?? [] as $switch)
                        @include('vendor-views.store._row', ['on' => $state($switch)])
                    @endforeach
                    <label class="wm-field"><span>{{ $money('packaging_price') }}</span><input name="extra_packaging_amount" value="{{ $number($config?->extra_packaging_amount) }}" placeholder="0" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                @elseif ($part === 'low_stock')
                    <label class="wm-field"><span>{{ __('panel.pieces_left') }}</span><input name="minimum_stock_for_warning" value="{{ $number($config?->minimum_stock_for_warning) }}" placeholder="0" inputmode="numeric" autocomplete="off" maxlength="7" dir="ltr"></label>
                @else
                    <label class="wm-field"><span>{{ __('panel.tax_number') }}</span><input name="gst" value="{{ $store->gst_code }}" autocomplete="off" maxlength="100" dir="ltr"></label>
                    <label class="wg-check"><input type="checkbox" name="gst_on" value="1" @checked($store->gst_status)>{{ __('panel.tax_number_on') }}</label>
                @endif
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go" disabled>{{ __('panel.save') }}</button>
            </form>
        @endforeach
    </div>

    @if ($holidays !== null)
        @include('vendor-views.store._holidays')
    @endif
@endsection
