{{-- Who works for Waddy in this dashboard (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\TeamDeskController;
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\TeamDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $full = OrderBoard::name(...);
    $asked = array_filter(['q' => $with['typed'], 'role' => $with['role'], 'zone' => $with['zone']]);
    $about = $mine->mapWithKeys(fn ($role) => [$role->id => implode(' · ', TeamDesk::summary(TeamDesk::words($role)))]);
    $fill = fn ($person) => json_encode(['name' => $full($person), 'phone' => $person->phone, 'email' => $person->email, 'role_id' => $person->role_id, 'zone_id' => $person->zone_id ?? '']);
@endphp
@section('title', __('admin.page_team'))
@include('admin-views.team._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ __('admin.page_team') }}</h1>
            @if ($mine->isNotEmpty())<button type="button" class="wp-go as-new" data-open="ws-person" data-fill="{}" data-kept="" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('panel.team_add') }}</button>@endif</div>
        <p class="wp-about">{{ __('admin.team_lead') }}</p>
        <div class="wh-card at-address"><p><b>{{ __('admin.team_address') }}</b><small>{{ __('admin.team_address_about') }}</small></p><bdi dir="ltr">{{ $address }}</bdi><button type="button" class="wb-plain" data-copy="{{ $address }}" data-said="{{ __('admin.copied') }}">{{ __('admin.copy') }}</button></div>
        @if ($total > 1)
            <div class="mo-filter">
                <form data-filter role="search">
                    <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('panel.team_find') }}" aria-label="{{ __('panel.team_find') }}"></label>
                    <select name="role" aria-label="{{ __('panel.team_role') }}"><option value="">{{ __('admin.team_every_role') }}</option><option value="{{ TeamDesk::OWNER }}" @selected($with['role'] === TeamDesk::OWNER)>{{ __('panel.team_owner') }}</option>@foreach ($roles as $role)<option value="{{ $role->id }}" @selected($with['role'] === $role->id)>{{ $role->name }}</option>@endforeach</select>
                    @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                    <a class="wb-plain mo-chip" href="{{ route('admin.team.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
                </form>
            </div>
        @endif
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('panel.team_none_found') }}</p>
        @else
            <section class="wh-card ws-card">
                <ul class="ws-people at-people">
                    @foreach ($rows as $person)
                        @php($owner = (int) $person->role_id === TeamDesk::OWNER)
                        <li>
                            @include('admin-views.people._face', ['name' => $full($person), 'photo' => TeamDesk::photo($person)])
                            <p><b><bdi>{{ $full($person) }}</bdi> @if ($person->id === auth('admin')->id())<i>{{ __('panel.team_you') }}</i>@endif</b><small><bdi dir="ltr">{{ $person->email }}</bdi></small>@if ($person->phone)<small><bdi dir="ltr">{{ $person->phone }}</bdi></small>@endif</p>
                            <p class="ws-role"><b>{{ TeamDeskController::role($person) }}</b><small>{{ $owner ? __('panel.team_owner_about') : TeamDeskController::zone($person) }}</small></p>
                            @if (TeamDesk::mayChange($person))
                                <div class="wg-acts">
                                    @if ($person->is_logged_in && $person->login_remember_token)<form action="{{ route('admin.team.out', $person->id) }}" data-send data-ask="{{ __('admin.team_out_ask', ['name' => $full($person)]) }}">@csrf<button class="wp-link">{{ __('panel.sign_out') }}</button></form>@endif
                                    <button type="button" class="wp-link" data-open="ws-person" data-fill="{{ $fill($person) }}" data-action="{{ route('admin.team.save', $person->id) }}" data-title="{{ __('panel.team_edit', ['name' => $full($person)]) }}" data-pictures="{{ json_encode(['image' => TeamDesk::photo($person)]) }}" data-kept="1">{{ __('panel.edit') }}</button>
                                    <form action="{{ route('admin.team.drop', $person->id) }}" data-send data-ask="{{ __('panel.team_remove_ask', ['name' => $full($person)]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.team_remove') }}</button></form>
                                </div>
                            @elseif ($person->id === auth('admin')->id())
                                <div class="wg-acts"><a class="wp-link" href="{{ route('admin.settings') }}">{{ __('admin.profile') }}</a></div>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @include('vendor-views.money._pages', ['list' => $rows])
            </section>
        @endif
    </div>

    @if ($mine->isNotEmpty())
        <dialog class="wd-dialog wp-dialog wg-dialog" id="ws-person" aria-labelledby="ws-person-title">
            <form action="{{ route('admin.team.add') }}" data-send novalidate autocomplete="off">
                @csrf
                <header><h2 id="ws-person-title">{{ __('panel.team_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <div class="ws-who">
                    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.team_photo'), 'about' => __('panel.optional'), 'ratio' => '1'])
                    <div>
                        <label class="wm-field"><span>{{ __('panel.team_name') }}</span><input name="name" maxlength="100" placeholder="{{ __('panel.team_name_example') }}" autocomplete="off" dir="auto"></label>
                        <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" maxlength="20" placeholder="01000000000" autocomplete="off" dir="ltr"></label>
                    </div>
                </div>
                <label class="wm-field"><span>{{ __('panel.team_role') }}</span><select name="role_id" data-abouts="{{ json_encode($about) }}"><option value="">{{ __('admin.choose') }}</option>@foreach ($mine as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select><small data-about hidden></small></label>
                @if ($tied === null && $zones->isNotEmpty())
                    <label class="wm-field"><span>{{ __('admin.col_zone') }}</span><select name="zone_id"><option value="">{{ __('admin.team_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}">{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select><small>{{ __('admin.team_zone_about') }}</small></label>
                @endif
                <label class="wm-field"><span>{{ __('admin.owner_email') }}</span><input type="email" name="email" maxlength="100" autocomplete="off" dir="ltr"></label>
                <div class="wm-field"><label for="as-password">{{ __('admin.owner_password') }}</label>
                    <span class="as-password"><input id="as-password" name="password" type="text" value="" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="72" dir="ltr"><button type="button" class="wb-plain" data-password>{{ __('admin.owner_password_make') }}</button></span>
                    <small data-kept-note hidden>{{ __('admin.team_password_kept') }}</small><small>{{ __('admin.team_password_about') }}</small></div>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.save') }}</button>
            </form>
        </dialog>
    @endif
@endsection
