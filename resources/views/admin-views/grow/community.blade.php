{{-- Maadi Community: what runs, what is planned, and where it is on. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\CommunityDesk;
    use App\Services\Community;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $zoneName = fn ($zone) => $zone->display_name ?: $zone->name;
@endphp
@section('title', __('admin.page_community'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_community') }}</h1><p class="al-about">{{ __('admin.cm_about') }}</p></div>
            <a class="wp-go as-new" href="{{ route('admin.grow.community.new') }}">{{ $icon('plus') }}{{ __('admin.cm_new') }}</a>
        </div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_community') }}">@foreach ($counts as $each => $count)<a href="{{ route('admin.grow.community', $each === 'running' ? [] : ['show' => $each]) }}" @if ($each === $state) aria-current="page" @endif>{{ __("admin.cm_state_$each") }} <b>{{ number_format($count) }}</b></a>@endforeach</nav>
        @if ($posts->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.cm_none') }}</p>
        @endif
        <ul class="gr-notes">@foreach ($posts as $post)
            <li class="wh-card">
                @if ($post->image)<img src="{{ \App\CentralLogics\Helpers::get_full_url(Community::PICTURES, $post->image, \App\CentralLogics\Helpers::getDisk()) }}" alt="" loading="lazy" width="72" height="72">@endif
                <div><h2><a class="wm-a" href="{{ route('admin.grow.community.post', $post->id) }}" dir="auto">{{ $post->say('title') }}</a></h2>
                    <p class="gr-tags"><span>{{ __("admin.cm_kind_$post->kind") }}</span>@if ($post->ask !== 'none')<span>{{ __("admin.cm_ask_$post->ask") }}</span>@endif<span>{{ $post->zone ? $zoneName($post->zone) : __('admin.rep_every_zone') }}</span>@if ($post->pinned)<span>{{ __('admin.cm_pinned') }}</span>@endif
                        <time>{{ __('admin.cm_until', ['day' => CommunityDesk::day($post->show_until)]) }}</time></p></div>
                <div class="wg-acts"><span>@if ($post->ask !== 'none'){{ trans_choice('admin.cm_answers', $post->votes_count + $post->ideas_count, ['count' => number_format($post->votes_count + $post->ideas_count)]) }}@elseif ($post->interests_count){{ trans_choice('admin.cm_interested', $post->interests_count, ['count' => number_format($post->interests_count)]) }}@endif</span>
                    <span class="gr-on">@include('vendor-views.grow._switch', ['url' => route('admin.grow.community.turn', $post->id), 'on' => $post->is_on, 'label' => __('admin.cm_switch', ['name' => $post->say('title')])])</span></div>
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $posts])
        @foreach ($zones as $zone)
            @php $now = $settings[$zone->id] ?? ['on' => false, 'en' => Community::usualName($zone), 'ar' => Community::usualName($zone)]; @endphp
            <form class="wh-card gr-place cm-area" action="{{ route('admin.grow.community.settings') }}" data-send novalidate>
                @csrf
                <input type="hidden" name="zone" value="{{ $zone->id }}">
                <label class="ws-row"><p><b>{{ __('admin.cm_area', ['zone' => $zoneName($zone)]) }}</b><small>{{ __('admin.cm_area_about') }}</small></p><span class="wp-switch"><input type="checkbox" role="switch" name="on" value="1" @checked($now['on'])><i></i></span></label>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name_en" value="{{ $now['en'] }}" maxlength="40" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name_ar" value="{{ $now['ar'] }}" maxlength="40" dir="auto" autocomplete="off"></label>
                </div>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-plain">{{ __('panel.save') }}</button>
            </form>
        @endforeach
    </div>
@endsection
