{{-- One setting. Needs key, about, value; the texts are admin.st_{key} and st_{key}_about. --}}
@php
    use App\Services\AdminPanel\SettingsBook;
    [$type, $name] = [$about[0], __("admin.st_$key")];
    $more = trans()->has("admin.st_{$key}_about") ? __("admin.st_{$key}_about") : null;
    $number = in_array($type, ['money', 'percent', 'decimal', 'count'], true);
@endphp
<fieldset class="st-one" id="{{ $key }}" @if (!$number && !in_array($type, ['time', 'version', 'phone'], true)) data-wide @endif @isset($about['when']) data-when="{{ $about['when'] }}" @endisset>
    @if ($type === 'switch')
        <input type="hidden" name="{{ $key }}" value="0">
        <label class="ws-row"><p><b>{{ $name }}</b>@if ($more)<small>{{ $more }}</small>@endif</p><span class="wp-switch"><input type="checkbox" role="switch" name="{{ $key }}" value="1" @checked($value === '1')><i></i></span></label>
    @elseif ($type === 'choice')
        <fieldset class="wg-seg"><legend>{{ $name }}</legend>@foreach ($about['of'] as $one)<label><input type="radio" name="{{ $key }}" value="{{ $one }}" @checked($one === $value)><span>{{ __("admin.st_{$key}_$one") }}</span></label>@endforeach</fieldset>
        @if ($more)<small class="wg-small">{{ $more }}</small>@endif
    @elseif ($type === 'image')
        <div class="st-picture" @if ($about['ratio'] === '1') data-small @endif>@include('vendor-views.grow._picture', ['name' => $key, 'label' => $name, 'about' => $more, 'ratio' => $about['ratio'], 'pictureNow' => $value ? \App\CentralLogics\Helpers::get_full_url($about['folder'] ?? 'business', $value, \App\CentralLogics\Helpers::getDisk()) : null])</div>
    @elseif (in_array($type, ['secret', 'keyfile', 'upload'], true))
        <label class="wm-field st-key"><span>{{ $name }}@if (!($about['need'] ?? false)) <small>{{ __('panel.optional') }}</small>@endif</span>
            @if ($type === 'keyfile')<textarea name="{{ $key }}" rows="4" maxlength="{{ $about['max'] }}" dir="ltr" autocomplete="off" spellcheck="false" placeholder="{{ __($value === '' ? 'admin.st_key_paste' : 'admin.st_key_new') }}"></textarea>
            @elseif ($type === 'upload')<input type="file" name="{{ $key }}" accept=".p8">
            @else<input type="password" name="{{ $key }}" maxlength="{{ $about['max'] ?? 500 }}" dir="ltr" autocomplete="new-password" data-1p-ignore data-lpignore="true" placeholder="{{ __($value === '' ? 'admin.st_key_paste' : 'admin.st_key_new') }}">@endif
            @if ($more)<small>{{ $more }}</small>@endif</label>
        <p class="st-kept" @if ($value === '') data-none @endif>@if ($value === '')<span>{{ __('admin.st_key_none') }}</span>@else<span>{{ __('admin.st_key_kept') }} <bdi dir="ltr">{{ $value }}</bdi></span>@if (!($about['need'] ?? false) && $type !== 'upload')<label><input type="checkbox" name="remove[]" value="{{ $key }}"> {{ __('admin.st_key_remove') }}</label>@endif @endif</p>
    @elseif ($type === 'show')
        <label class="wm-field"><span>{{ $name }}</span><input value="{{ $value }}" readonly dir="ltr">@if ($more)<small>{{ $more }}</small>@endif</label>
    @elseif ($type === 'place')
        @php [$latitude, $longitude] = array_pad(explode(', ', $value), 2, ''); @endphp
        <p class="st-name">{{ $name }}</p>@if ($more)<small class="wg-small">{{ $more }}</small>@endif
        @include('admin-views.stores._place', ['latitude' => $latitude, 'longitude' => $longitude])
    @else
        <label class="wm-field"><span>{{ $name }}@if (in_array($type, ['text', 'long', 'phone', 'email', 'url', 'version'], true) && !($about['need'] ?? false)) <small>{{ __('panel.optional') }}</small>@endif</span>
            @if ($type === 'list')<select name="{{ $key }}">@foreach (SettingsBook::options($about, $value) as $one => $words)<option value="{{ $one }}" @selected((string) $one === $value)>{{ $words }}</option>@endforeach</select>
            @elseif ($type === 'long')<textarea name="{{ $key }}" rows="3" maxlength="{{ $about['max'] }}" dir="auto">{{ $value }}</textarea>
            @elseif ($number)<input name="{{ $key }}" value="{{ $value }}" inputmode="{{ $type === 'count' ? 'numeric' : 'decimal' }}" maxlength="12" dir="ltr" autocomplete="off">
            @else<input type="{{ ['phone' => 'tel', 'email' => 'email', 'time' => 'time'][$type] ?? 'text' }}" name="{{ $key }}" value="{{ $value }}" maxlength="{{ $about['max'] ?? 500 }}" @if ($type === 'version') inputmode="decimal" placeholder="1.0" @elseif ($type === 'url') inputmode="url" placeholder="https://" @endif dir="{{ $type === 'text' ? 'auto' : 'ltr' }}" autocomplete="off" spellcheck="false">@if ($type === 'door')<small dir="ltr">{{ url('login') }}/…</small>@endif @endif
            @if ($more)<small>{{ $more }}</small>@endif</label>
    @endif
</fieldset>
