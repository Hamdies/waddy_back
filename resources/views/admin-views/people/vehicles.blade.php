{{-- What riders ride, for which distances (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\StoreWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $plain = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $mine = app()->getLocale() === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
@endphp
@section('title', __('admin.page_vehicles'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as al pe">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_vehicles') }}</h1><p class="al-about">{{ __('admin.vehicles_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="pe-vehicle" data-fill="{}">{{ $icon('plus') }}{{ __('admin.vehicle_new') }}</button>
        </div>
        @if ($vehicles->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.vehicle_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.rd_vehicle') }}</th><th scope="col">{{ __('admin.vehicle_rides') }}</th><th scope="col">{{ __('admin.vehicle_extra') }}</th><th scope="col">{{ __('admin.tab_riders') }}</th><th></th></tr></thead>
                <tbody>@foreach ($vehicles as $vehicle)
                    @php
                        $names = StoreWords::written($vehicle, 'type');
                        $called = $names[$mine[0]] ?: ($names[$mine[1]] ?: $vehicle->getRawOriginal('type'));
                        [$from, $to, $extra] = [$plain($vehicle->starting_coverage_area), $plain($vehicle->maximum_coverage_area), $plain($vehicle->extra_charges)];
                        $many = (int) ($riders[$vehicle->id] ?? 0);
                    @endphp
                    <tr><td><b dir="auto">{{ $called }}</b></td>
                        <td data-label="{{ __('admin.vehicle_rides') }}">{{ __('admin.vehicle_km', ['from' => $from, 'to' => $to]) }}</td>
                        <td data-label="{{ __('admin.vehicle_extra') }}">{{ $extra > 0 ? StoreOrderBoard::money($extra) : '–' }}</td>
                        <td data-label="{{ __('admin.tab_riders') }}">@if ($many)<a class="wm-a" href="{{ route('admin.people.riders', ['vehicle' => $vehicle->id]) }}">{{ number_format($many) }}</a>@else 0 @endif</td>
                        <td><div class="wg-acts">
                            @include('vendor-views.grow._switch', ['url' => route('admin.people.riders.vehicles.turn', $vehicle->id), 'on' => (bool) $vehicle->status, 'label' => __('panel.item_on_of', ['name' => $called])])
                            <button type="button" class="wp-link" data-open="pe-vehicle" data-fill="{{ json_encode($names + ['from' => $from, 'to' => $to, 'extra' => $extra]) }}" data-action="{{ route('admin.people.riders.vehicles.save', $vehicle->id) }}" data-title="{{ __('admin.word_edit', ['name' => $called]) }}">{{ __('panel.edit') }}</button>
                            @unless ($many)<form action="{{ route('admin.people.riders.vehicles.drop', $vehicle->id) }}" data-send data-ask="{{ __('admin.word_delete_ask', ['name' => $called]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>@endunless
                        </div></td></tr>
                @endforeach</tbody></table>
            </section>
        @endif
    </div>
    <dialog class="wd-dialog wp-dialog wg-dialog" id="pe-vehicle" aria-labelledby="pe-vehicle-title">
        <form action="{{ route('admin.people.riders.vehicles.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="pe-vehicle-title">{{ __('admin.vehicle_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="en" maxlength="191" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="ar" maxlength="191" dir="rtl" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.vehicle_from') }}</span><input name="from" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.vehicle_to') }}</span><input name="to" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
            </div>
            <label class="wm-field"><span>{{ __('admin.vehicle_extra') }}</span><input name="extra" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"><small>{{ __('admin.vehicle_extra_about') }}</small></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
