{{-- The accounts customers send money to, and what they fill in afterwards (AD-8). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\TransferWaysController as Ways;
    use App\Support\AppClock;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $asked = fn ($row) => trim($row['customer_placeholder'] ?? '') ?: Ways::label($row['customer_input'] ?? '');
    $usual = ['id' => '', 'name' => '', 'account' => [['name' => '', 'value' => '']], 'ask' => [['name' => __('admin.tw_usual_sender'), 'needed' => true], ['name' => __('admin.tw_usual_number'), 'needed' => true]]];
@endphp
@section('title', __('admin.page_payment_bank'))
@include('admin-views.setup._files')
@section('content')
    <div class="mo as pe gr st">
        <div class="ao-head"><div><h1>{{ __('admin.page_payment_bank') }}</h1><p class="al-about">{{ __('admin.tw_about') }}</p></div><button type="button" class="wp-go st-new" data-way="{{ json_encode($usual) }}">{{ $icon('plus') }}{{ __('admin.tw_add') }}</button></div>
        @unless ($open)<p class="ao-tip">{{ __('admin.tw_closed') }} <a href="{{ route('admin.setup.show', 'cards') }}#offline_payment_status">{{ __('admin.tw_closed_go') }}</a></p>@endunless
        @if ($ways->isEmpty())<section class="wh-card"><p class="ch-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('admin.tw_none') }}</p></section>@endif
        <ul class="st-ways">@foreach ($ways as $way)
            @php $fill = ['id' => $way->id, 'name' => $way->method_name, 'account' => array_map(fn ($row) => ['name' => Ways::label($row['input_name'] ?? ''), 'value' => $row['input_data'] ?? ''], $way->method_fields ?? []), 'ask' => array_map(fn ($row) => ['name' => $asked($row), 'needed' => !empty($row['is_required'])], $way->method_informations ?? [])]; @endphp
            <li class="wh-card" @if (!$way->status) data-off @endif>
                <div class="wg-top"><h2 dir="auto">{{ $way->method_name }}</h2>@include('vendor-views.grow._switch', ['url' => route('admin.setup.transfers.turn', $way->id), 'on' => $way->status, 'label' => __('admin.camp_switch', ['name' => $way->method_name])])</div>
                <dl>@foreach ($fill['account'] as $row)<div><dt><bdi>{{ $row['name'] }}</bdi></dt><dd><bdi>{{ $row['value'] }}</bdi></dd></div>@endforeach</dl>
                <p class="wg-small">{{ __('admin.tw_asks') }} <b><bdi>{{ implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_column($fill['ask'], 'name')) }}</bdi></b></p>
                <div class="wg-acts"><button type="button" class="wp-link" data-way="{{ json_encode($fill) }}" aria-label="{{ __('admin.word_edit', ['name' => $way->method_name]) }}">{{ __('panel.edit') }}</button>
                    <form action="{{ route('admin.setup.transfers.drop', $way->id) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $way->method_name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad" aria-label="{{ __('admin.word_delete', ['name' => $way->method_name]) }}">{{ __('panel.delete') }}</button></form></div>
            </li>
        @endforeach</ul>
        @if ($history->isNotEmpty())<section class="wh-card st-changes"><details class="wg-more"><summary><span><b>{{ __('admin.st_changes') }}</b><small>{{ __('admin.st_changes_last', ['name' => $history[0]->who ?: __('admin.st_nobody'), 'when' => $history[0]->at->locale(app()->getLocale())->diffForHumans()]) }}</small></span></summary>
            <ul class="gr-prizes">@foreach ($history as $one)<li><div>@if ($one->old)<small><bdi>{{ $one->old }}</bdi></small>@endif<b><bdi>{{ $one->new ?: __('admin.method_away') }}</bdi></b></div>
                <small><bdi>{{ $one->who ?: __('admin.st_nobody') }}</bdi> · <time dir="auto">{{ $one->at->copy()->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') }}</time></small></li>@endforeach</ul>
        </details></section>@endif
    </div>
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="st-way" aria-labelledby="st-way-title">
        <form action="{{ route('admin.setup.transfers.save') }}" data-send novalidate>
            @csrf
            <input type="hidden" name="id">
            <header><h2 id="st-way-title" data-new="{{ __('admin.tw_add') }}" data-old="{{ __('admin.tw_edit') }}"></h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('admin.tw_name') }}</span><input name="name" maxlength="100" autocomplete="off" placeholder="InstaPay"></label>
            @foreach (['account', 'ask'] as $part)<fieldset class="st-rows" data-rows="{{ $part }}"><legend>{{ __("admin.tw_$part") }}</legend><p class="wg-small">{{ __("admin.tw_{$part}_about") }}</p>
                <ul></ul><button type="button" class="wp-link" data-more>{{ __("admin.tw_{$part}_more") }}</button>
                <template><li>
                    <label class="wm-field"><span>{{ __("admin.tw_{$part}_name") }}</span><input data-part="name" maxlength="{{ $part === 'ask' ? 100 : 60 }}" autocomplete="off" dir="auto"></label>
                    @if ($part === 'account')<label class="wm-field"><span>{{ __('admin.tw_account_value') }}</span><input data-part="value" maxlength="200" autocomplete="off" dir="auto"></label>
                    @else<label class="wg-check"><input type="checkbox" value="1" data-part="needed"><span>{{ __('admin.method_needed') }}</span></label>@endif
                    <button type="button" class="wp-x" data-less aria-label="{{ __('admin.method_field_drop') }}">{{ $icon('close') }}</button>
                </li></template>
            </fieldset>@endforeach
            <label class="wm-field"><span>{{ __('admin.me_now') }}</span><input type="password" name="current" maxlength="72" autocomplete="current-password" dir="ltr"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
