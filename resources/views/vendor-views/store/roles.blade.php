{{-- What each role may open (RD-6): seven permissions as in the app, and single pages under them. --}}
@extends('layouts.vendor.next')

@php
    use App\Http\Controllers\Vendor\CustomRoleController;
    use App\Services\StoreTeamService;
    $icon = fn ($name) => \App\Support\VendorDesign::icon($name);
    $food = $store->module?->module_type === 'food';
    $perm = fn ($key) => 'panel.perm_' . $key . ($food && in_array($key, ['prep', 'menu'], true) ? '_food' : '');
    $page = fn ($key) => __('panel.' . (['orders' => 'perm_orders', 'chat' => 'messages', 'sales' => 'role_reports', 'offers' => 'role_offers', 'settings' => 'role_settings'][$key] ?? $key));
    $mine = $me ? StoreTeamService::modulesOf($me->role) : null;
    $has = fn ($modules) => array_keys(array_filter(array_merge(...array_values($parts)), fn ($keys) => in_array($keys[0], $modules, true)));
    $people = fn ($role) => $members[$role->id] ?? collect();
@endphp

@section('title', __('panel.roles'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.roles') }}</h1>
        <button type="button" class="wp-go" data-open="ws-role" data-fill="{}" data-parts="[]">{{ $icon('plus') }}{{ __('panel.role_new') }}</button>
    </div>
    <p class="wp-about">{{ __('panel.roles_lead') }}</p>
    <ul class="wg-cards">
        @foreach ($roles as $role)
            @php($modules = StoreTeamService::modulesOf($role))
            @php($open = $has($modules))
            <li class="wh-card">
                <div class="wg-top"><div><h2>{{ CustomRoleController::name($role) }}</h2><p title="{{ $people($role)->map(fn ($person) => trim("$person->f_name $person->l_name"))->implode(', ') }}">{{ trans_choice('panel.role_people', $people($role)->count()) }}</p></div></div>
                <ul class="ws-can">
                    @foreach ($parts as $key => $pages)
                        @php($some = count(array_intersect(array_keys($pages), $open)))
                        @if ($some)<li @if ($some < count($pages)) data-some @endif>{{ $some < count($pages) ? __('panel.role_some', ['name' => __($perm($key))]) : __($perm($key)) }}</li>@endif
                    @endforeach
                </ul>
                @if ($me && $me->employee_role_id == $role->id)
                    <p class="wg-small">{{ __('panel.role_own') }}</p>
                @elseif (!StoreTeamService::mayGive($me, $modules))
                    <p class="wg-small">{{ __('panel.role_above') }}</p>
                @else
                    <div class="wg-acts">
                        <button type="button" class="wp-link" data-open="ws-role" data-fill="{{ json_encode(['name' => $role->name]) }}" data-action="{{ route('vendor.custom-role.update', $role->id) }}" data-title="{{ __('panel.role_edit', ['name' => CustomRoleController::name($role)]) }}" data-parts="{{ json_encode($open) }}">{{ __('panel.edit') }}</button>
                        @if (!$role->system_key && $people($role)->isEmpty())
                            <form action="{{ route('vendor.custom-role.delete', $role->id) }}" data-send data-ask="{{ __('panel.role_delete_ask', ['name' => $role->name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ul>

    <dialog class="wd-dialog wp-dialog wg-dialog" id="ws-role" aria-labelledby="ws-role-title">
        <form action="{{ route('vendor.custom-role.store') }}" data-send novalidate>
            @csrf
            <header><h2 id="ws-role-title">{{ __('panel.role_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('panel.role_title') }}</span><input name="name" maxlength="60" placeholder="{{ __('panel.role_title_example') }}" autocomplete="off"></label>
            <fieldset class="ws-perms">
                <legend>{{ __('panel.role_can') }}</legend>
                @foreach ($parts as $key => $pages)
                    <div class="ws-perm">
                        <label class="wg-check"><input type="checkbox" data-perm @if (count($pages) === 1) name="parts[]" value="{{ array_key_first($pages) }}" @disabled($mine !== null && array_diff(current($pages), $mine)) @endif><span><b>{{ __($perm($key)) }}</b><small>{{ __($perm($key) . '_about') }}</small></span></label>
                        @if (count($pages) > 1)
                            <details><summary>{{ __('panel.role_pages') }}</summary>
                                @foreach ($pages as $part => $keys)
                                    <label class="wg-check"><input type="checkbox" name="parts[]" value="{{ $part }}" @disabled($mine !== null && array_diff($keys, $mine))>{{ $page($part) }}</label>
                                @endforeach
                            </details>
                        @endif
                    </div>
                @endforeach
            </fieldset>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
