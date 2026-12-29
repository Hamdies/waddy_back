{{-- A password to give to the rider. Needs needed. --}}
<div class="wm-field"><label for="as-password">{{ __($needed ? 'admin.owner_password' : 'admin.owner_password_new') }}</label>
    <span class="as-password"><input id="as-password" name="password" type="text" value="" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="72" dir="ltr"><button type="button" class="wb-plain" data-password>{{ __('admin.owner_password_make') }}</button></span>
    <small>{{ __($needed ? 'admin.rd_password_about' : 'admin.rd_password_new_about') }}</small></div>
