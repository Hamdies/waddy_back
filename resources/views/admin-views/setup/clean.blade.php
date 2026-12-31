{{-- Old rows that can go (AD-8). What is on the list is fixed in CleanUp. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\CleanUp;
    use App\Support\AppClock;
@endphp
@section('title', __('admin.page_clean'))
@include('admin-views.setup._files')
@section('content')
    <div class="mo as pe gr st">
        <div class="ao-head"><div><h1>{{ __('admin.page_clean') }}</h1><p class="al-about">{{ __('admin.clean_about') }}</p></div></div>
        <form class="gr-rules st-clean" action="{{ route('admin.setup.clean.go') }}" data-send data-ask="{{ __('admin.clean_ask') }}" novalidate>
            @csrf
            <section class="wh-card">
                <fieldset class="wg-seg"><legend>{{ __('admin.clean_older') }}</legend>@foreach (CleanUp::AGES as $days)<label><input type="radio" name="days" value="{{ $days }}" @checked($days === CleanUp::USUAL)><span>{{ __("admin.clean_days_$days") }}</span></label>@endforeach</fieldset>
                <div class="st-olds">@foreach ($counts as $group => $many)
                    <label class="ws-row"><p><b>{{ __("admin.clean_$group") }}</b><small>{{ __("admin.clean_{$group}_about") }}</small></p>
                        <span class="st-many" data-many="{{ json_encode(array_map(fn ($one) => [$one, $one ? __('admin.clean_rows', ['many' => number_format($one)]) : __('admin.clean_none')], $many)) }}">{{ $many[CleanUp::USUAL] ? __('admin.clean_rows', ['many' => number_format($many[CleanUp::USUAL])]) : __('admin.clean_none') }}</span>
                        <input type="checkbox" name="groups[]" value="{{ $group }}" @disabled(!$many[CleanUp::USUAL])></label>
                @endforeach</div>
            </section>
            <p class="ao-tip st-gap">{{ __('admin.clean_never') }}</p>
            <div class="wh-card st-save">
                <label class="wm-field"><span>{{ __('admin.me_now') }}</span><input type="password" name="current" maxlength="72" autocomplete="current-password" dir="ltr"></label>
                <p class="wp-wrong" role="alert" hidden></p><button class="wp-go" disabled>{{ __('admin.clean_go') }}</button>
            </div>
        </form>
        @if ($history->isNotEmpty())<section class="wh-card st-changes st-clean"><h2>{{ __('admin.clean_history') }}</h2>
            <ul class="gr-prizes">@foreach ($history as $one)<li><div><b>{{ __("admin.clean_$one->group") }}</b><small>{{ __('admin.clean_gone', ['many' => number_format($one->many)]) }} · {{ __('admin.clean_older') }} {{ __("admin.clean_days_$one->days") }}</small></div>
                <small><bdi>{{ $one->who ?: __('admin.st_nobody') }}</bdi> · <time dir="auto">{{ $one->at->copy()->timezone(AppClock::timezone())->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') }}</time></small></li>@endforeach</ul>
        </section>@endif
    </div>
@endsection
