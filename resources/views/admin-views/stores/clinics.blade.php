{{-- The vet clinics of the Pets app (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Models\VetClinic;
    use App\Services\AdminPanel\ClinicDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $keep = array_filter(['pet' => $with['pet'], 'service' => $with['service'], 'q' => $with['typed']]);
    $today = strtolower(now(VetClinic::TIMEZONE)->format('l'));
@endphp
@section('title', __('admin.page_vets'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_vets') }}</h1><p class="al-about">{{ __('admin.vc_about') }}</p></div><a class="wp-go as-new" href="{{ route('admin.stores.clinics.new') }}">{{ $icon('plus') }}{{ __('admin.vc_add') }}</a></div>
        @if ($waiting)<div class="ao-tip pe-gap">{{ $icon('store') }}<p><b>{{ trans_choice('admin.need_clinics', $waiting, ['count' => $waiting]) }}</b></p><a class="wb-plain" href="{{ route('admin.stores.clinics.applications') }}">{{ __('admin.need_check') }}</a></div>@endif
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['all', 'on', 'off'] as $each)<a href="{{ route('admin.stores.clinics', ($each === 'all' ? [] : ['show' => $each]) + $keep) }}" @if ($each === $with['show']) aria-current="page" @endif>{{ __("admin.vc_show_$each") }}</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search">
            @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.vc_find') }}" aria-label="{{ __('admin.vc_find') }}"></label>
            <select name="pet" aria-label="{{ __('admin.vc_pets') }}"><option value="">{{ __('admin.vc_every_pet') }}</option>@foreach (VetClinic::SPECIES as $pet)<option value="{{ $pet }}" @selected($pet === $with['pet'])>{{ __("messages.clinic_species_$pet") }}</option>@endforeach</select>
            <select name="service" aria-label="{{ __('admin.vc_services') }}"><option value="">{{ __('admin.vc_every_service') }}</option>@foreach (VetClinic::SERVICES as $service)<option value="{{ $service }}" @selected($service === $with['service'])>{{ __("messages.clinic_service_$service") }}</option>@endforeach</select>
        </form></div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($keep || $with['show'] !== 'all' ? 'panel.search_empty' : 'admin.vc_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.vc_clinic') }}</th><th scope="col">{{ __('admin.vc_pets') }}</th><th scope="col">{{ __('admin.vc_today') }}</th><th scope="col">{{ __('panel.phone') }}</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    @php
                        $name = $row->localizedName();
                        $open = $row->isOpenNow();
                    @endphp
                    <tr>
                        <td><span class="gr-who">@include('admin-views.people._face', ['name' => $name, 'photo' => $row->logoUrl()])<span><a class="wm-a" href="{{ route('admin.stores.clinics.show', $row->id) }}"><b dir="auto">{{ $name }}</b></a>@if (!$row->is_active)<small>{{ __('admin.vc_hidden') }}</small>@elseif ($row->address)<small dir="auto">{{ \Illuminate\Support\Str::limit($row->address, 60) }}</small>@endif</span></span></td>
                        <td data-label="{{ __('admin.vc_pets') }}">{{ collect($row->species)->map(fn ($pet) => __("messages.clinic_species_$pet"))->implode(__('panel.comma')) ?: '–' }}</td>
                        <td data-label="{{ __('admin.vc_today') }}"><span>{{ ClinicDesk::time(ClinicDesk::week($row)[$today]) }}@if ($open !== null)<small>{{ __($open ? 'admin.vc_open_now' : 'admin.vc_closed_now') }}</small>@endif</span></td>
                        <td data-label="{{ __('panel.phone') }}">@if ($row->phone)<a class="wm-a" href="tel:{{ $row->phone }}" dir="ltr">{{ $row->phone }}</a>@else – @endif</td>
                        <td><div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.stores.clinics.turn', $row->id), 'on' => $row->is_active, 'label' => __('admin.vc_switch', ['name' => $name])])<a class="wp-link" href="{{ route('admin.stores.clinics.show', $row->id) }}">{{ __('panel.edit') }}</a></div></td>
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
@endsection
