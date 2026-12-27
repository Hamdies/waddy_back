{{-- Who works in the store (RD-6). --}}
@extends('layouts.vendor.next')

@php
    use App\Http\Controllers\Vendor\CustomRoleController;
    use App\Http\Controllers\Vendor\EmployeeController;
    use App\Services\StoreTeamService;
    use Illuminate\Support\Carbon;
    $icon = fn ($name) => \App\Support\VendorDesign::icon($name);
    $full = fn ($person) => trim("$person->f_name $person->l_name");
    $seen = fn ($person) => ($person->last_active_at ?? null) ? Carbon::parse($person->last_active_at)->locale(app()->getLocale())->diffForHumans() : __('panel.team_seen_never');
    $tone = ['active' => 'paid', 'invited' => '', 'suspended' => 'refused'];
    $may = fn ($person) => (!$me || $me->id !== $person->id) && StoreTeamService::mayGive($me, StoreTeamService::modulesOf($person->role));
    $fill = fn ($person) => json_encode(['name' => $full($person), 'phone' => $person->phone, 'role_id' => $person->employee_role_id, 'email' => EmployeeController::email($person)]);
    $photo = fn ($person) => $person->getRawOriginal('image') ? $person->image_full_url : null;
@endphp

@section('title', __('panel.team'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.team') }}</h1>
        @if ($total)<a class="wp-plain" href="{{ route('vendor.employee.export', array_filter(['type' => 'excel', 'search' => $search])) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>@endif
        <button type="button" class="wp-go" data-open="ws-person" data-fill="{}" data-kept="">{{ $icon('plus') }}{{ __('panel.team_add') }}</button>
    </div>
    <p class="wp-about">{{ __('panel.team_lead') }}</p>
    @if ($total > 8)
        <form class="wp-search wm-search ws-find" role="search">{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.team_find') }}" aria-label="{{ __('panel.team_find') }}"></form>
    @endif

    <section class="wh-card ws-card">
        <ul class="ws-people">
            @if ($search === '' && $owner)
                <li>
                    <span class="wp-photo">@if ($photo($owner))<img src="{{ $photo($owner) }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($full($owner), 0, 1)) }}@endif</span>
                    <p><b>{{ $full($owner) }} @if (!$me)<i>{{ __('panel.team_you') }}</i>@endif</b><small><bdi dir="ltr">{{ $owner->phone }}</bdi></small></p>
                    <p class="ws-role"><b>{{ __('panel.team_owner') }}</b><small>{{ __('panel.team_owner_about') }}</small></p>
                </li>
            @endif
            @foreach ($members as $person)
                @php($state = StoreTeamService::status($person))
                <li @if ($state === 'suspended') class="ws-off" @endif>
                    <span class="wp-photo" data-tone="{{ $person->id % 4 }}">@if ($photo($person))<img src="{{ $photo($person) }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($full($person), 0, 1)) }}@endif</span>
                    <p><b>{{ $full($person) }} @if ($me?->id === $person->id)<i>{{ __('panel.team_you') }}</i>@endif</b><small><bdi dir="ltr">{{ $person->phone }}</bdi></small><small>{{ EmployeeController::email($person) ?: __('panel.team_app_only') }}</small></p>
                    <p class="ws-role"><b>{{ $person->role ? CustomRoleController::name($person->role) : __('panel.team_no_role') }}</b>@if ($state === 'active')<small>{{ __('panel.team_seen') }}: {{ $seen($person) }}</small>@else<span class="wm-state" data-state="{{ $tone[$state] }}">{{ __("panel.team_is_$state") }}</span>@endif</p>
                    @if ($may($person))
                        <div class="wg-acts">
                            @include('vendor-views.grow._switch', ['url' => route('vendor.employee.status', $person->id), 'on' => $state !== 'suspended', 'label' => __('panel.team_switch', ['name' => $full($person)])])
                            <button type="button" class="wp-link" data-open="ws-person" data-fill="{{ $fill($person) }}" data-action="{{ route('vendor.employee.update', $person->id) }}" data-title="{{ __('panel.team_edit', ['name' => $full($person)]) }}" data-pictures="{{ json_encode(['image' => $photo($person)]) }}" data-kept="1">{{ __('panel.edit') }}</button>
                            <form action="{{ route('vendor.employee.delete', $person->id) }}" data-send data-ask="{{ __('panel.team_remove_ask', ['name' => $full($person)]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.team_remove') }}</button></form>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if ($members->isEmpty())<p class="wm-none">{{ __($search === '' ? 'panel.team_none' : 'panel.team_none_found') }}</p>@endif
        @include('vendor-views.money._pages', ['list' => $members])
    </section>

    <dialog class="wd-dialog wp-dialog wg-dialog" id="ws-person" aria-labelledby="ws-person-title">
        <form action="{{ route('vendor.employee.store') }}" data-send novalidate autocomplete="off">
            @csrf
            <header><h2 id="ws-person-title">{{ __('panel.team_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="ws-who">
                @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.team_photo'), 'about' => __('panel.optional'), 'ratio' => '1'])
                <div>
                    <label class="wm-field"><span>{{ __('panel.team_name') }}</span><input name="name" maxlength="100" placeholder="{{ __('panel.team_name_example') }}" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" maxlength="20" placeholder="01000000000" autocomplete="off" dir="ltr"></label>
                </div>
            </div>
            <label class="wm-field"><span>{{ __('panel.team_role') }}</span><select name="role_id">@foreach ($mine as $role)<option value="{{ $role->id }}">{{ CustomRoleController::name($role) }}</option>@endforeach</select></label>
            <details class="wg-more"><summary>{{ __('panel.team_computer') }} <small>{{ __('panel.optional') }}</small></summary>
                <label class="wm-field"><span>{{ __('panel.team_email') }}</span><input type="email" name="email" maxlength="100" autocomplete="off" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.team_password') }}</span><input type="password" name="password" maxlength="72" autocomplete="new-password" dir="ltr"><small data-kept-note hidden>{{ __('panel.team_password_kept') }}</small><small>{{ __('panel.password_rules') }}</small></label>
            </details>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
