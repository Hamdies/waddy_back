{{-- Places customers sent in: accept one, or not (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_spots_ideas'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_spots_ideas') }}</h1><p class="al-about">{{ __('admin.sp_ideas_about') }}</p></div></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['waiting', 'accepted', 'refused'] as $each)<a href="{{ route('admin.grow.spots.ideas', $each === 'waiting' ? [] : ['show' => $each]) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.sp_ideas_$each") }}</a>@endforeach</nav>
        @if ($ideas->isEmpty())<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __("admin.sp_ideas_none_$show") }}</p>@endif
        <ul class="gr-notes gr-ideas">@foreach ($ideas as $idea)
            @php $photo = SpotsDesk::picture('place_submissions', $idea->image); @endphp
            <li class="wh-card">
                @if ($photo)<a href="{{ $photo }}" target="_blank" rel="noopener noreferrer"><img src="{{ $photo }}" alt="{{ __('admin.rev_photo') }}" width="112" height="112" loading="lazy" onerror="this.parentNode.remove()"></a>@endif
                <div>
                    <h2 dir="auto">{{ $idea->title }}</h2>
                    <p class="wg-small">{{ implode(' · ', array_filter([$idea->category?->localized_name, $idea->created_at ? StoreOrderBoard::day($idea->created_at) : null])) }}</p>
                    @if (trim((string) $idea->description) !== '')<p dir="auto">{{ $idea->description }}</p>@endif
                    @if ($idea->address)<p class="wg-small" dir="auto">{{ $idea->address }}</p>@endif
                    <p class="wg-small">@if ($idea->latitude !== null)<a class="ap-its" href="https://www.google.com/maps?q={{ (float) $idea->latitude }},{{ (float) $idea->longitude }}" target="_blank" rel="noopener noreferrer">{{ __('admin.sp_on_map') }}</a>@else{{ __('admin.sp_no_pin') }}@endif @if ($idea->phone)· <bdi dir="ltr">{{ $idea->phone }}</bdi>@endif @if ($idea->instagram)· <bdi dir="ltr">{{ $idea->instagram }}</bdi>@endif</p>
                    @if ($idea->admin_note)<p class="wg-small">{{ __('admin.sp_note') }}: <bdi>{{ $idea->admin_note }}</bdi></p>@endif
                    @include('admin-views.grow._spot_who', ['user' => $idea->user])
                </div>
                <div class="wg-acts">
                    @if ($show === 'waiting')<a class="wp-plain" href="{{ route('admin.grow.spots.places.new', ['idea' => $idea->id]) }}">{{ __('admin.sp_idea_take') }}</a>
                        <button type="button" class="wp-link" data-open="gr-refuse" data-fill="{}" data-action="{{ route('admin.grow.spots.ideas.refuse', $idea->id) }}" data-title="{{ __('admin.sp_idea_refuse_title', ['name' => $idea->title]) }}">{{ __('admin.sp_idea_refuse') }}</button>
                    @elseif ($idea->approvedPlace)<a class="wp-link" href="{{ route('admin.grow.spots.place', $idea->approved_place_id) }}">{{ __('admin.sp_idea_place') }}</a>@endif
                    @if ($show !== 'accepted')<form action="{{ route('admin.grow.spots.ideas.drop', $idea->id) }}" data-send data-ask="{{ __('admin.sp_idea_ask', ['name' => $idea->title]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>@endif
                </div>
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $ideas])
    </div>
    @if ($show === 'waiting')<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-refuse" aria-labelledby="gr-refuse-title">
        <form action="" data-send novalidate>
            @csrf
            <header><h2 id="gr-refuse-title" dir="auto">{{ __('admin.sp_idea_refuse') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('admin.sp_note') }} <small>{{ __('panel.optional') }}</small></span><textarea name="note" rows="3" maxlength="500" dir="auto"></textarea><small>{{ __('admin.sp_note_about') }}</small></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.sp_idea_refuse') }}</button>
        </form>
    </dialog>@endif
@endsection
