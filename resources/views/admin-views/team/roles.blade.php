{{-- What each role may open (AD-6): the parts of the menu, and single pages under them. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\TeamDesk;
    use App\Support\AdminAccess;
    use App\Support\StoreWords;
    $icon = \App\Support\VendorDesign::icon(...);
    $own = (int) auth('admin')->user()->role_id;
    $names = fn ($role) => StoreWords::written($role, 'name');
@endphp
@section('title', __('admin.page_roles'))
@include('admin-views.team._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ __('admin.page_roles') }}</h1>
            @if ($may)<button type="button" class="wp-go as-new" data-open="ws-role" data-fill="{}" data-parts="[]">{{ $icon('plus') }}{{ __('panel.role_new') }}</button>@endif</div>
        <p class="wp-about">{{ __($may ? 'admin.roles_lead' : 'admin.role_zone') }}</p>
        <ul class="wg-cards">
            <li class="wh-card">
                <div class="wg-top"><div><h2>{{ __('panel.team_owner') }}</h2><p title="{{ ($people[TeamDesk::OWNER] ?? collect())->implode(', ') }}">{{ trans_choice('panel.role_people', count($people[TeamDesk::OWNER] ?? [])) }}</p></div></div>
                <ul class="ws-can"><li>{{ __('panel.team_owner_about') }}</li></ul>
                <p class="wg-small">{{ __('admin.role_owner_about') }}</p>
            </li>
            @foreach ($roles as $role)
                @php($words = TeamDesk::words($role))
                @php($count = count($people[$role->id] ?? []))
                <li class="wh-card">
                    <div class="wg-top"><div><h2>{{ $role->name }}</h2><p title="{{ ($people[$role->id] ?? collect())->implode(', ') }}">{{ trans_choice('panel.role_people', $count) }}</p></div></div>
                    <ul class="ws-can">@forelse (TeamDesk::summary($words) as $line)<li @if (str_contains($line, ':')) data-some @endif>{{ $line }}</li>@empty<li data-some>{{ __('admin.role_empty') }}</li>@endforelse</ul>
                    @if ($role->id === $own)
                        <p class="wg-small">{{ __('panel.role_own') }}</p>
                    @elseif (TeamDesk::mayChangeRole($role))
                        <div class="wg-acts">
                            <button type="button" class="wp-link" data-open="ws-role" data-fill="{{ json_encode(['name_en' => $names($role)['en'], 'name_ar' => $names($role)['ar']]) }}" data-action="{{ route('admin.team.roles.save', $role->id) }}" data-title="{{ __('panel.role_edit', ['name' => $role->name]) }}" data-parts="{{ json_encode(TeamDesk::boxes($words)) }}">{{ __('panel.edit') }}</button>
                            @if (!$count)<form action="{{ route('admin.team.roles.drop', $role->id) }}" data-send data-ask="{{ __('panel.role_delete_ask', ['name' => $role->name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>@endif
                        </div>
                    @elseif ($may)
                        <p class="wg-small">{{ __('panel.role_above') }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    @if ($may)
        <dialog class="wd-dialog wp-dialog wg-dialog" id="ws-role" aria-labelledby="ws-role-title">
            <form action="{{ route('admin.team.roles.add') }}" data-send novalidate>
                @csrf
                <header><h2 id="ws-role-title">{{ __('panel.role_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.role_name_en') }}</span><input name="name_en" maxlength="60" placeholder="Night shift" autocomplete="off" dir="ltr"></label>
                    <label class="wm-field"><span>{{ __('admin.role_name_ar') }}</span><input name="name_ar" maxlength="60" placeholder="وردية الليل" autocomplete="off" dir="rtl"></label>
                </div>
                <fieldset class="ws-perms">
                    <legend>{{ __('panel.role_can') }}</legend>
                    @foreach (TeamDesk::AREAS as $area => $boxes)
                        <div class="ws-perm">
                            <label class="wg-check"><input type="checkbox" data-perm><span><b>{{ __("admin.$area") }}</b><small>{{ __("admin.may_area_$area") }}</small></span></label>
                            <details><summary>{{ __('panel.role_pages') }}</summary>
                                @foreach ($boxes as $box => $needs)
                                    <label class="wg-check"><input type="checkbox" name="parts[]" value="{{ $box }}" @disabled(!AdminAccess::mayGiveRights($needs))><span>{{ __("admin.may_$box") }}@if (in_array($box, TeamDesk::STRONG, true))<small class="at-strong">{{ __("admin.may_{$box}_about") }}</small>@endif</span></label>
                                @endforeach
                            </details>
                        </div>
                    @endforeach
                </fieldset>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.save') }}</button>
            </form>
        </dialog>
    @endif
@endsection
