{{-- One page of settings, made from SettingsBook (AD-8). --}}
@extends('layouts.admin.next')
@php
    // Two columns, each card in the shorter one. A map or a picture takes more room than a switch.
    $columns = [[], []];
    $long = [0, 0];
    foreach ($cards as $card => $fields) {
        $side = $long[1] < $long[0] ? 1 : 0;
        $columns[$side][$card] = $fields;
        $long[$side] += 1 + array_sum(array_map(fn ($about) => ['place' => 6, 'long' => 2, 'image' => 2, 'choice' => 2][$about[0]] ?? 1, $fields));
    }
@endphp
@section('title', __("admin.page_set_$page"))
@include('admin-views.setup._files', $map ? ['map' => true, 'areas' => [], 'zoned' => false] : [])
@section('content')
    <div class="mo as pe gr st">
        <div class="ao-head"><div><h1>{{ __("admin.page_set_$page") }}</h1><p class="al-about">{{ __("admin.st_page_$page") }}</p></div></div>
        <form class="gr-rules st-form" action="{{ route('admin.setup.save', $page) }}" data-send data-edit novalidate>
            @csrf
            <input type="hidden" name="was" value="{{ json_encode($values) }}">
            <div @class(['st-columns', 'st-single' => !$columns[1]])>@foreach (array_filter($columns) as $column)<div class="as-side">@foreach ($column as $card => $fields)
                <section class="wh-card"><h2>{{ __("admin.st_card_$card") }}</h2>@if (trans()->has("admin.st_card_{$card}_about"))<p class="wg-small">{{ __("admin.st_card_{$card}_about") }}</p>@endif
                    <div class="st-fields">@foreach ($fields as $key => $about)@include('admin-views.setup._field', ['value' => $values[$key]])@endforeach</div>
                </section>
            @endforeach</div>@endforeach</div>
            <div class="wh-card st-save">
                @if ($careful)<label class="wm-field"><span>{{ __('admin.me_now') }}</span><input type="password" name="current" maxlength="72" autocomplete="current-password" dir="ltr"></label>@endif
                <p class="wp-wrong" role="alert" hidden></p><button class="wp-go" disabled>{{ __('panel.save') }}</button>
            </div>
        </form>
        @if ($page === 'mail')<form class="wh-card st-try" action="{{ route('admin.setup.mail') }}" data-send>@csrf<h2>{{ __('admin.st_mail_try') }}</h2><p class="wg-small">{{ __('admin.st_mail_try_about') }}</p>
            <div><label class="wm-field"><span>{{ __('admin.st_mail_to') }}</span><input type="email" name="to" maxlength="191" dir="ltr" value="{{ auth('admin')->user()->email }}"></label><button class="wp-plain">{{ __('admin.st_mail_go') }}</button></div><p class="wp-wrong" role="alert" hidden></p></form>@endif
        @if ($changes->isNotEmpty())<section class="wh-card st-changes"><details class="wg-more"><summary><span><b>{{ __('admin.st_changes') }}</b><small>{{ __('admin.st_changes_last', ['name' => $changes[0]->who ?: __('admin.st_nobody'), 'when' => $changes[0]->at->locale(app()->getLocale())->diffForHumans()]) }}</small></span></summary>
            <ul class="gr-prizes">@foreach ($changes as $one)<li><div><b>{{ __("admin.st_$one->key") }}</b><small>@if ($one->new === __('admin.st_new_picture')){{ $one->new }}@else<bdi>{{ $one->old }}</bdi> {{ app()->getLocale() === 'ar' ? '←' : '→' }} <bdi>{{ $one->new }}</bdi>@endif</small></div>
                <small><bdi>{{ $one->who ?: __('admin.st_nobody') }}</bdi> · <time dir="auto">{{ $one->at->copy()->timezone(\App\Support\AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') }}</time></small></li>@endforeach</ul>
        </details></section>@endif
    </div>
@endsection
