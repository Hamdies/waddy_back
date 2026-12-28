{{-- A password to give to the owner. Needs needed. --}}
<div class="wm-field"><label for="as-password">{{ __($needed ? 'admin.owner_password' : 'admin.owner_password_new') }}</label>
    <span class="as-password"><input id="as-password" name="password" type="text" value="" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="72" dir="ltr" @required($needed) data-need="{{ __('admin.owner_password') }}"><button type="button" class="wb-plain" data-password>{{ __('admin.owner_password_make') }}</button></span>
    <small>{{ __($needed ? 'admin.owner_password_about' : 'admin.owner_password_new_about') }}</small></div>
