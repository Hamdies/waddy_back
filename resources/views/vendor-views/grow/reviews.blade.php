{{-- What customers wrote, and the store's answers (RD-5, S8). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\ReviewReplies;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $drawn = fn (int $stars) => str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
    $here = array_filter(['show' => $show === 'all' ? null : $show, 'search' => $search]);
@endphp

@section('title', __('panel.reviews'))

@include('vendor-views.grow._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.reviews') }}</h1>
    <div class="wg-reviews">
        <section class="wh-card wg-score">
            <strong>{{ $total ? number_format($average, 1) : '–' }}</strong><span class="wg-stars" aria-hidden="true">{{ $drawn((int) round($average)) }}</span><p>{{ __('panel.reviews_of', ['count' => number_format($total)]) }}</p>
            <ol>@foreach ($stars as $star => $many)<li><span aria-label="{{ __('panel.stars_of', ['count' => $star]) }}">{{ $star }} <i aria-hidden="true">★</i></span><span class="wg-bar" aria-hidden="true"><i style="inline-size:{{ $total ? round(100 * $many / $total) : 0 }}%"></i></span><b>{{ number_format($many) }}</b></li>@endforeach</ol>
        </section>
        <div>
            <div class="wm-dates">
                <nav class="wm-chips" aria-label="{{ __('panel.reviews') }}">
                    @foreach ($count as $choice => $many)<a href="{{ route('vendor.reviews', array_filter(['show' => $choice === 'all' ? null : $choice, 'search' => $search])) }}" @if ($choice === $show) aria-current="true" @endif>{{ __("panel.reviews_$choice") }} <b>{{ number_format($many) }}</b></a>@endforeach
                </nav>
                <div class="wm-files">@foreach (['excel' => 'Excel', 'csv' => 'CSV'] as $type => $label)<a class="wp-plain" href="{{ route('vendor.reviewsExport', ['export_type' => $type] + $here) }}">{{ $label }}</a>@endforeach</div>
                <form class="wp-search wm-search" role="search">@if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.reviews_find') }}" aria-label="{{ __('panel.reviews_find') }}"></form>
            </div>
            @if ($reviews->isEmpty())
                <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.reviews_none') }}</p></section>
            @endif
            <ul class="wg-list">
                @foreach ($reviews as $review)
                    @php($who = trim("{$review->customer?->f_name} {$review->customer?->l_name}") ?: __('panel.customer'))
                    @php($answer = trim((string) $review->reply))
                    <li class="wh-card">
                        <div class="wg-top"><div><h2><bdi>{{ $who }}</bdi></h2><p><span class="wg-stars" role="img" aria-label="{{ __('panel.stars_of', ['count' => (int) $review->rating]) }}">{{ $drawn(max(0, min(5, (int) $review->rating))) }}</span> {{ StoreOrderBoard::day($review->created_at) }}</p></div>
                            @if ($canReply && $answer === '')<button type="button" class="wh-do" data-reply data-open="wg-reply" data-fill="{}" data-action="{{ route('vendor.review-reply', $review->id) }}" data-who="{{ $who }}" data-stars="{{ $drawn(max(0, min(5, (int) $review->rating))) }}" data-comment="{{ $review->comment }}" data-replies="{{ json_encode(ReviewReplies::for((int) $review->rating, $review->comment)) }}">{{ __('panel.need_review_do') }}</button>@endif</div>
                        @if (trim((string) $review->comment) !== '')<p class="wg-words" dir="auto">{{ $review->comment }}</p>@endif
                        <p class="wg-small">{{ $review->item?->name }}@if ($review->order_id) · {{ __('panel.review_order') }} <bdi>#{{ $review->order_id }}</bdi>@endif</p>
                        @if ($answer !== '')
                            <div class="wg-answer"><b>{{ __('panel.review_yours') }}</b><p dir="auto">{{ $answer }}</p>@if ($canReply)<button type="button" class="wp-link" data-reply data-open="wg-reply" data-fill="{{ json_encode(['reply' => $answer]) }}" data-action="{{ route('vendor.review-reply', $review->id) }}" data-who="{{ $who }}" data-stars="{{ $drawn(max(0, min(5, (int) $review->rating))) }}" data-comment="{{ $review->comment }}" data-replies="{{ json_encode(ReviewReplies::for((int) $review->rating, $review->comment)) }}">{{ __('panel.review_change') }}</button>@endif</div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @include('vendor-views.money._pages', ['list' => $reviews])
        </div>
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-reply" aria-labelledby="wg-reply-title">
        <form action="" data-send>
            @csrf
            <header><h2 id="wg-reply-title">{{ __('panel.need_review_title') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <blockquote class="wg-quote"><b></b> <span class="wg-stars"></span><p dir="auto"></p></blockquote>
            <small class="wg-small">{{ __('panel.review_ready') }}</small><div class="wh-ready" data-ready></div>
            <label class="wm-field"><span>{{ __('panel.need_review_words') }}</span><textarea name="reply" rows="4" maxlength="1000" required dir="auto"></textarea><small>{{ __('panel.need_review_public') }}</small></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.need_review_send') }}</button>
        </form>
    </dialog>
@endsection
