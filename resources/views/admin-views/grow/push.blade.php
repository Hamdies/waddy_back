{{-- Notifications to all customers, stores or riders (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\PushDeskController;
    use App\Support\VendorDesign;
    use Illuminate\Support\Carbon;
    $icon = VendorDesign::icon(...);
    $zoneName = fn ($zone) => $zone->display_name ?: $zone->name;
@endphp
@section('title', __('admin.tab_push'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.tab_push') }}</h1><p class="al-about">{{ __('admin.push_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="gr-push" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.push_new') }}</button>
        </div>
        @if ($counts->sum())<nav class="wm-chips ao-chips" aria-label="{{ __('admin.push_who') }}"><a href="{{ route('admin.grow.push') }}" @unless ($who) aria-current="page" @endunless>{{ __('admin.push_all') }} <b>{{ number_format($counts->sum()) }}</b></a>@foreach (PushDeskController::WHO as $one)<a href="{{ route('admin.grow.push', ['who' => $one]) }}" @if ($who === $one) aria-current="page" @endif>{{ __("admin.push_to_$one") }} <b>{{ number_format($counts[$one] ?? 0) }}</b></a>@endforeach</nav>@endif
        @if ($notes->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.push_none') }}</p>
        @endif
        <ul class="gr-notes">@foreach ($notes as $note)
            <li class="wh-card">
                @if ($note->image)<img src="{{ $note->image_full_url }}" alt="" loading="lazy" width="72" height="72">@endif
                <div><h2 dir="auto">{{ $note->title }}</h2><p dir="auto">{{ $note->description }}</p>
                    <p class="gr-tags"><span>{{ __("admin.push_to_$note->tergat") }}</span><span>{{ $note->zone_id ? ($note->zone ? $zoneName($note->zone) : '–') : __('admin.rep_every_zone') }}</span><time datetime="{{ $note->created_at }}">{{ Carbon::parse($note->created_at)->locale(app()->getLocale())->translatedFormat('j M Y, g:i a') }}</time></p></div>
                <div class="wg-acts">
                    <span class="gr-on">@include('vendor-views.grow._switch', ['url' => route('admin.grow.push.turn', $note->id), 'on' => $note->status, 'label' => __('admin.push_listed_of', ['name' => $note->title])])<b>{{ __('admin.push_in_app') }}</b></span>
                    <button type="button" class="wp-link" data-open="gr-push" data-fill="{{ json_encode(['who' => $note->tergat, 'zone' => (string) $note->zone_id, 'title' => $note->title, 'text' => $note->description]) }}">{{ __('panel.ad_again') }}</button>
                    <form action="{{ route('admin.grow.push.drop', $note->id) }}" data-send data-ask="{{ __('admin.push_drop_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                </div>
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $notes])
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-push" aria-labelledby="gr-push-title">
        <form action="{{ route('admin.grow.push.send') }}" data-send data-ask="{{ __('admin.push_ask') }}" data-phones="{{ json_encode($phones) }}" data-reach="{{ __('admin.push_reach') }}" novalidate>
            @csrf
            <header><h2 id="gr-push-title">{{ __('admin.push_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.push_who') }}</span><select name="who">@foreach (PushDeskController::WHO as $one)<option value="{{ $one }}">{{ __("admin.push_to_$one") }}</option>@endforeach</select></label>
                <label class="wm-field"><span>{{ __('admin.rep_zone') }}</span><select name="zone">@unless ($mine)<option value="">{{ __('admin.rep_every_zone') }}</option>@endunless @foreach ($zones as $zone)<option value="{{ $zone->id }}">{{ $zoneName($zone) }}</option>@endforeach</select></label>
            </div>
            <p class="wg-small" data-reached></p>
            <label class="wm-field"><span>{{ __('admin.push_title') }}</span><input name="title" maxlength="191" dir="auto" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('admin.push_text') }}</span><textarea name="text" rows="3" maxlength="1000" dir="auto"></textarea></label>
            <details class="wg-more"><summary>{{ __('panel.banner_picture') }} <small>{{ __('panel.optional') }}</small></summary>@include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('panel.banner_picture'), 'about' => __('admin.push_picture'), 'ratio' => 3])</details>
            <div class="gr-phone" aria-hidden="true"><small>{{ __('admin.push_looks') }}</small><div><i>{{ $icon('sound') }}</i><p><b data-note="title" data-empty="{{ __('admin.push_title') }}" dir="auto"></b><span data-note="text" data-empty="{{ __('admin.push_text') }}" dir="auto"></span></p></div></div>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.push_send') }}</button>
        </form>
    </dialog>
@endsection
