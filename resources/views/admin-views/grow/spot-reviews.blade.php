{{-- What customers write about places; reported ones first (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SpotsDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_spots_reviews'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><h1>{{ __('admin.page_spots_reviews') }}</h1></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.sp_which') }}">@foreach (['reported', 'all', 'hidden'] as $each)<a href="{{ route('admin.grow.spots.reviews', array_filter(['show' => $each, 'q' => $typed])) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.sp_reviews_$each") }}@if ($each === 'reported' && $reported) <b>{{ number_format($reported) }}</b>@endif</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search"><input type="hidden" name="show" value="{{ $show }}"><label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.sp_find_reviews') }}" aria-label="{{ __('admin.sp_find_reviews') }}"></label></form></div>
        @if ($show === 'reported' && $reviews->isNotEmpty())<p class="wp-about">{{ __('admin.sp_reported_about') }}</p>@endif
        @if ($reviews->isEmpty())<p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.sp_reviews_none_$show") }}</p>@endif
        <ul class="wg-list gr-reviews">@foreach ($reviews as $review)
            @php
                $why = $reports[$review->id] ?? collect();
                $photo = SpotsDesk::picture('place_reviews', $review->getRawOriginal('image'));
            @endphp
            <li @class(['wh-card', 'al-hidden' => $review->is_flagged])>
                <div class="wg-top"><div><h2><bdi>{{ SpotsDesk::name($review->place) }}</bdi>@if ($review->is_flagged) <span class="wm-state">{{ __('admin.rev_is_hidden') }}</span>@endif</h2><p>@if ($review->rating)<span class="wg-stars" role="img" aria-label="{{ __('panel.stars_of', ['count' => $review->rating]) }}">{{ str_repeat('★', $review->rating) . str_repeat('☆', 5 - $review->rating) }}</span> @endif{{ $review->created_at ? StoreOrderBoard::day($review->created_at) : '' }}</p></div>
                    <div class="al-acts">
                        @if (!$review->is_flagged)<form action="{{ route('admin.grow.spots.reviews.turn', $review->id) }}" data-send @if ($why->isEmpty()) data-ask="{{ __('admin.rev_hide_ask') }}" @endif>@csrf<input type="hidden" name="status" value="0"><button class="wp-plain">{{ __('admin.rev_hide') }}</button></form>@endif
                        @if ($review->is_flagged || $why->isNotEmpty())<form action="{{ route('admin.grow.spots.reviews.turn', $review->id) }}" data-send>@csrf<input type="hidden" name="status" value="1"><button class="wp-plain">{{ __($review->is_flagged ? 'admin.rev_show' : 'admin.sp_review_fine') }}</button></form>@endif
                        @if ($review->is_flagged && $why->isNotEmpty())<form action="{{ route('admin.grow.spots.reviews.turn', $review->id) }}" data-send>@csrf<input type="hidden" name="status" value="0"><button class="wp-plain">{{ __('admin.sp_review_keep') }}</button></form>@endif
                        <form action="{{ route('admin.grow.spots.reviews.drop', $review->id) }}" data-send data-ask="{{ __('admin.sp_review_ask') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></div></div>
                @if ($why->isNotEmpty())<p class="ao-tip gr-why"><b>{{ trans_choice('admin.sp_reports', $why->count(), ['count' => $why->count()]) }}</b>@if ($words = $why->pluck('reason')->map(fn ($reason) => trim((string) $reason))->filter()->unique()->take(5)->implode(' · ')) <span dir="auto">{{ $words }}</span>@endif</p>@endif
                @if (trim((string) $review->review) !== '')<p class="wg-words" dir="auto">{{ $review->review }}</p>@endif
                @if ($photo)<div class="al-photos"><a href="{{ $photo }}" target="_blank" rel="noopener noreferrer"><img src="{{ $photo }}" alt="{{ __('admin.rev_photo') }}" width="72" height="72" loading="lazy" onerror="this.parentNode.remove()"></a></div>@endif
                @include('admin-views.grow._spot_who', ['user' => $review->user])
            </li>
        @endforeach</ul>
        @include('vendor-views.money._pages', ['list' => $reviews])
    </div>
@endsection
