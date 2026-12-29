{{-- Your own details and password (AD-6). --}}
@extends('layouts.admin.next')
@section('title', __('admin.profile'))
@include('admin-views.team._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ __('admin.profile') }}</h1></div>
        <div class="ws-two">
            <form class="wh-card ws-card" action="{{ route('admin.settings.update') }}" data-send data-edit novalidate>
                @csrf
                <h2>{{ __('panel.profile_who') }}</h2>
                <div class="ws-who">
                    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.team_photo'), 'about' => __('panel.optional'), 'ratio' => '1', 'pictureNow' => \App\Services\AdminPanel\TeamDesk::photo($me)])
                    <div>
                        <label class="wm-field"><span>{{ __('panel.first_name') }}</span><input name="f_name" value="{{ $me->f_name }}" maxlength="100" autocomplete="given-name" dir="auto"></label>
                        <label class="wm-field"><span>{{ __('panel.last_name') }}</span><input name="l_name" value="{{ $me->l_name }}" maxlength="100" autocomplete="family-name" dir="auto"></label>
                    </div>
                </div>
                <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $me->phone }}" maxlength="20" autocomplete="tel" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('admin.owner_email') }}</span><input type="email" name="email" value="{{ $me->email }}" data-was="{{ $me->email }}" maxlength="100" autocomplete="email" dir="ltr"></label>
                <label class="wm-field" data-needs-password hidden><span>{{ __('admin.me_now') }}</span><input type="password" name="current" maxlength="72" autocomplete="current-password" dir="ltr"><small>{{ __('admin.me_email_about') }}</small></label>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go" disabled>{{ __('panel.save') }}</button>
            </form>
            <form class="wh-card ws-card" id="password" action="{{ route('admin.settings-password') }}" data-send data-edit novalidate>
                @csrf
                <div><h2>{{ __('panel.password') }}</h2><p class="wg-small">{{ __('panel.password_rules') }} {{ __('admin.me_password_about') }}</p></div>
                <input type="email" value="{{ $me->email }}" autocomplete="username" hidden>
                <label class="wm-field"><span>{{ __('admin.me_now') }}</span><input type="password" name="current" maxlength="72" autocomplete="current-password" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.team_password') }}</span><input type="password" name="password" maxlength="72" autocomplete="new-password" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.password_again') }}</span><input type="password" name="confirm_password" maxlength="72" autocomplete="new-password" dir="ltr"></label>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go" disabled>{{ __('panel.password_save') }}</button>
            </form>
        </div>
    </div>
@endsection
