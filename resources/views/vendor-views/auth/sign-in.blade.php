@extends('layouts.vendor.door')
@section('title', __('panel.sign_title'))

{{-- One page with four steps; sign-in.js shows one at a time. --}}
@section('content')
    <section data-step="password">
        <h1>{{ __('panel.sign_title') }}</h1>
        <p class="si-about">{{ __('panel.sign_about') }}</p>
        <form action="{{ route('vendor.sign-in.password') }}" method="post">
            <label for="si-who">{{ __('panel.sign_who') }}</label>
            <input id="si-who" name="who" type="text" inputmode="email" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="190" dir="auto" required autofocus>
            <label for="si-password">{{ __('panel.password') }}</label>
            <div class="si-secret">
                <input id="si-password" name="password" type="password" autocomplete="current-password" maxlength="190" dir="ltr" required>
                <button type="button" data-peek="si-password">{{ __('panel.sign_show') }}</button>
            </div>
            <p class="si-caps" hidden>{{ __('panel.sign_caps') }}</p>
            <div class="si-row">
                <label class="si-check"><input type="checkbox" name="stay" value="1" checked>{{ __('panel.sign_stay') }}</label>
                <button type="button" class="si-link" data-to="forgot">{{ __('panel.sign_forgot') }}</button>
            </div>
            <p class="si-wrong" role="alert" hidden></p>
            <button class="si-go">{{ __('panel.sign_go') }}</button>
        </form>
        <p class="si-or"><span>{{ __('panel.sign_or') }}</span></p>
        <button type="button" class="si-other" data-to="phone">{{ \App\Support\VendorDesign::icon('call') }}{{ __('panel.sign_by_code') }}</button>
        @if ($canJoin)
            <p class="si-join">{{ __('panel.sign_new') }} <a href="{{ route('restaurant.create') }}">{{ __('panel.sign_join') }}</a></p>
        @endif
    </section>

    <section data-step="phone" hidden>
        <button type="button" class="si-back" data-to="password">{{ __('panel.sign_back') }}</button>
        <h1>{{ __('panel.sign_by_code') }}</h1>
        <p class="si-about">{{ __('panel.sign_code_about') }}</p>
        <form action="{{ route('vendor.sign-in.send-code') }}" method="post" data-then="code">
            <label for="si-phone">{{ __('panel.sign_phone') }}</label>
            <input id="si-phone" name="phone" type="tel" autocomplete="tel" maxlength="20" dir="ltr" placeholder="010 1234 5678" required>
            <p class="si-wrong" role="alert" hidden></p>
            <button class="si-go">{{ __('panel.sign_code_send') }}</button>
        </form>
    </section>

    <section data-step="code" hidden>
        <button type="button" class="si-back" data-to="phone">{{ __('panel.sign_code_other') }}</button>
        <h1>{{ __('panel.sign_code_title') }}</h1>
        <p class="si-about" id="si-sent"></p>
        <form action="{{ route('vendor.sign-in.code') }}" method="post">
            <input name="phone" type="hidden">
            <label for="si-code">{{ __('panel.sign_code') }}</label>
            <input id="si-code" class="si-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required>
            <label class="si-check"><input type="checkbox" name="stay" value="1" checked>{{ __('panel.sign_stay') }}</label>
            <p class="si-wrong" role="alert" hidden></p>
            <button class="si-go">{{ __('panel.sign_go') }}</button>
        </form>
        <div class="si-again">
            <button type="button" class="si-link" data-again="" disabled>{{ __('panel.sign_code_again') }}</button>
            <button type="button" class="si-link" data-again="sms" disabled>{{ __('panel.sign_code_sms') }}</button>
        </div>
    </section>

    <section data-step="forgot" hidden>
        <button type="button" class="si-back" data-to="password">{{ __('panel.sign_back') }}</button>
        <h1>{{ __('panel.sign_forgot_title') }}</h1>
        <p class="si-about">{{ __('panel.sign_forgot_about') }}</p>
        <form action="{{ route('vendor.sign-in.forgot') }}" method="post" data-then="sent">
            <label for="si-email">{{ __('panel.sign_email') }}</label>
            <input id="si-email" name="email" type="email" autocomplete="email" maxlength="190" dir="ltr" required>
            <p class="si-wrong" role="alert" hidden></p>
            <button class="si-go">{{ __('panel.sign_link_send') }}</button>
        </form>
        <p class="si-or"><span>{{ __('panel.sign_or') }}</span></p>
        <p class="si-about">{{ __('panel.sign_forgot_phone') }}</p>
        <button type="button" class="si-other" data-to="phone">{{ \App\Support\VendorDesign::icon('call') }}{{ __('panel.sign_by_code') }}</button>
    </section>

    <section data-step="sent" hidden>
        <span class="si-done">{{ \App\Support\VendorDesign::icon('check') }}</span>
        <h1>{{ __('panel.sign_sent_title') }}</h1>
        <p class="si-about" id="si-mailed"></p>
        <button type="button" class="si-other" data-to="password">{{ __('panel.sign_back') }}</button>
    </section>
@endsection
