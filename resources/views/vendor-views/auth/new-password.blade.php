@extends('layouts.vendor.door')
@section('title', __('panel.sign_new_password'))

@section('content')
    <section data-step="new">
        <h1>{{ __('panel.sign_new_password') }}</h1>
        <p class="si-about">{{ __('panel.sign_new_password_about', ['email' => "\u{2068}$email\u{2069}"]) }}</p>
        <form action="{{ route('vendor.sign-in.new-password') }}" method="post">
            <input type="hidden" name="token" value="{{ $token }}">
            {{-- So the browser keeps the new password with the right account. --}}
            <input type="text" name="who" value="{{ $email }}" autocomplete="username" hidden>
            <label for="si-password">{{ __('panel.sign_new_password') }}</label>
            <div class="si-secret">
                <input id="si-password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" dir="ltr" aria-describedby="si-rules" required autofocus>
                <button type="button" data-peek="si-password">{{ __('panel.sign_show') }}</button>
            </div>
            <ul class="si-rules" id="si-rules">
                @foreach (['length' => '.{8,}', 'letters' => '(?=.*[a-z])(?=.*[A-Z])', 'number' => '\d', 'sign' => '[^A-Za-z0-9\s]'] as $rule => $test)
                    <li data-test="{{ $test }}">{{ \App\Support\VendorDesign::icon('check') }}{{ __("panel.sign_rule_$rule") }}</li>
                @endforeach
            </ul>
            <p class="si-caps" hidden>{{ __('panel.sign_caps') }}</p>
            <p class="si-wrong" role="alert" hidden></p>
            <button class="si-go">{{ __('panel.sign_save') }}</button>
        </form>
    </section>
@endsection
