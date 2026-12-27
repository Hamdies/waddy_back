{{-- Your own details and password (RD-6). --}}
@extends('layouts.vendor.next')

@section('title', __('panel.profile'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.profile') }}</h1></div>
    <div class="ws-two">
        <form class="wh-card ws-card" action="{{ route('vendor.profile.update') }}" data-send data-edit novalidate>
            @csrf
            <h2>{{ __('panel.profile_who') }}</h2>
            <div class="ws-who">
                @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.team_photo'), 'about' => __('panel.optional'), 'ratio' => '1', 'pictureNow' => $me->getRawOriginal('image') ? $me->image_full_url : null])
                <div>
                    <label class="wm-field"><span>{{ __('panel.first_name') }}</span><input name="f_name" value="{{ $me->f_name }}" maxlength="100" autocomplete="given-name" dir="auto"></label>
                    <label class="wm-field"><span>{{ __('panel.last_name') }}</span><input name="l_name" value="{{ $me->l_name }}" maxlength="100" autocomplete="family-name" dir="auto"></label>
                </div>
            </div>
            <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $me->phone }}" maxlength="20" autocomplete="tel" dir="ltr"></label>
            <label class="wm-field"><span>{{ __('panel.email') }}</span><input type="email" name="email" value="{{ $email }}" maxlength="100" autocomplete="email" dir="ltr"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go" disabled>{{ __('panel.save') }}</button>
        </form>
        <form class="wh-card ws-card" id="password" action="{{ route('vendor.profile.settings-password') }}" data-send data-edit novalidate>
            @csrf
            <div><h2>{{ __('panel.password') }}</h2><p class="wg-small">{{ __('panel.password_rules') }}</p></div>
            <input type="email" value="{{ $email }}" autocomplete="username" hidden>
            <label class="wm-field"><span>{{ __('panel.team_password') }}</span><input type="password" name="password" maxlength="72" autocomplete="new-password" dir="ltr"></label>
            <label class="wm-field"><span>{{ __('panel.password_again') }}</span><input type="password" name="confirm_password" maxlength="72" autocomplete="new-password" dir="ltr"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go" disabled>{{ __('panel.password_save') }}</button>
        </form>
    </div>
@endsection
