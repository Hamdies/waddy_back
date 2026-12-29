{{-- What customers wrote about products of all stores (AD-5): hide it, or answer for the store. --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\ReviewReplies;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $drawn = fn (int $stars) => str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'store' => $with['store'], 'star' => $with['star'], 'q' => $with['typed']]);
    $here = fn (array $more) => route('admin.reviews.index', array_filter($more + $asked));
    [$mayOrder, $mayStore, $mayItem] = array_map(AdminAccess::can(...), ['admin.orders.show', 'admin.stores.show', 'admin.products.store.view']);
@endphp
@section('title', __('admin.tab_reviews'))
@include('admin-views.products._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head"><h1>{{ __('admin.tab_reviews') }}</h1></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.tab_reviews') }}">@foreach ($count as $show => $many)<a href="{{ $here(['show' => $show === 'all' ? null : $show]) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.rev_show_$show") }} <b>{{ number_format($many) }}</b></a>@endforeach</nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
                @if ($with['store'])<input type="hidden" name="store" value="{{ $with['store'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.rev_find') }}" aria-label="{{ __('admin.rev_find') }}"></label>
                <select name="star" aria-label="{{ __('admin.rev_stars') }}"><option value="">{{ __('admin.rev_every_star') }}</option>@foreach (range(5, 1) as $star)<option value="{{ $star }}" @selected($with['star'] === $star)>{{ $drawn($star) }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.reviews.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @if ($store)<p class="al-only"><span>{{ __('admin.rev_only') }} <b dir="auto">{{ $store->name }}</b></span><a class="wb-plain" href="{{ $here(['store' => null]) }}">{{ __('admin.items_all_stores') }}</a></p>@endif
        <div class="wg-reviews">
            <section class="wh-card wg-score">
                <strong>{{ $total ? number_format($average, 1) : '–' }}</strong><span class="wg-stars" aria-hidden="true">{{ $drawn((int) round($average)) }}</span><p>{{ __('panel.reviews_of', ['count' => number_format($total)]) }}</p>
                <ol>@foreach ($stars as $star => $many)<li><span aria-label="{{ __('panel.stars_of', ['count' => $star]) }}">{{ $star }} <i aria-hidden="true">★</i></span><span class="wg-bar" aria-hidden="true"><i style="inline-size:{{ $total ? round(100 * $many / $total) : 0 }}%"></i></span><b>{{ number_format($many) }}</b></li>@endforeach</ol>
            </section>
            <div>
                @if ($reviews->isEmpty())
                    <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($asked ? 'panel.search_empty' : 'panel.reviews_none') }}</p></section>
                @endif
                <ul class="wg-list">
                    @foreach ($reviews as $review)
                        @php $who = $review->who ?: __('panel.customer'); @endphp
                        <li @class(['wh-card', 'al-hidden' => !$review->status])>
                            <div class="wg-top"><div><h2><bdi>{{ $who }}</bdi>@if (!$review->status) <span class="wm-state">{{ __('admin.rev_is_hidden') }}</span>@endif</h2><p><span class="wg-stars" role="img" aria-label="{{ __('panel.stars_of', ['count' => $review->rating]) }}">{{ $drawn($review->rating) }}</span> {{ StoreOrderBoard::day($review->created_at) }}</p></div>
                                <div class="al-acts"><button type="button" class="wp-plain" data-reply data-open="wg-reply" data-fill="{{ json_encode(['reply' => $review->answer]) }}" data-action="{{ route('admin.reviews.answer', $review->id) }}" data-who="{{ $who }}" data-stars="{{ $drawn($review->rating) }}" data-comment="{{ $review->comment }}" data-replies="{{ json_encode(ReviewReplies::for($review->rating, $review->comment)) }}">{{ __($review->answer === '' ? 'panel.need_review_do' : 'admin.rev_change') }}</button>
                                    <form action="{{ route('admin.reviews.turn', $review->id) }}" data-send @if ($review->status) data-ask="{{ __('admin.rev_hide_ask') }}" @endif>@csrf<input type="hidden" name="status" value="{{ $review->status ? 0 : 1 }}"><button class="wp-plain">{{ __($review->status ? 'admin.rev_hide' : 'admin.rev_show') }}</button></form></div></div>
                            @if (trim((string) $review->comment) !== '')<p class="wg-words" dir="auto">{{ $review->comment }}</p>@endif
                            @if ($review->photos)<div class="al-photos">@foreach ($review->photos as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener"><img src="{{ $photo }}" alt="{{ __('admin.rev_photo') }}" width="72" height="72" loading="lazy"></a>@endforeach</div>@endif
                            <p class="wg-small">
                                @if ($mayStore)<a class="ap-its" href="{{ route('admin.stores.show', $review->store_id) }}"><bdi>{{ $review->store }}</bdi></a>@else<bdi>{{ $review->store }}</bdi>@endif
                                @if ($review->item) · @if ($mayItem)<a class="ap-its" href="{{ route('admin.products.store.view', ['store' => $review->store_id, 'id' => $review->item_id]) }}"><bdi>{{ $review->item }}</bdi></a>@else<bdi>{{ $review->item }}</bdi>@endif @endif
                                @if ($review->order_id) · @if ($mayOrder)<a class="ap-its" href="{{ route('admin.orders.show', $review->order_id) }}">{{ __('panel.review_order') }} <bdi>#{{ $review->order_id }}</bdi></a>@else{{ __('panel.review_order') }} <bdi>#{{ $review->order_id }}</bdi>@endif @endif
                            </p>
                            @if ($review->answer !== '')<div class="wg-answer"><b>{{ __('admin.rev_answer') }}</b><p dir="auto">{{ $review->answer }}</p></div>@endif
                        </li>
                    @endforeach
                </ul>
                @include('vendor-views.money._pages', ['list' => $reviews])
            </div>
        </div>
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-reply" aria-labelledby="wg-reply-title">
        <form action="" data-send>
            @csrf
            <header><h2 id="wg-reply-title">{{ __('admin.rev_answer_title') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <blockquote class="wg-quote"><b></b> <span class="wg-stars"></span><p dir="auto"></p></blockquote>
            <small class="wg-small">{{ __('panel.review_ready') }}</small><div class="wh-ready" data-ready></div>
            <label class="wm-field"><span>{{ __('admin.rev_answer') }}</span><textarea name="reply" rows="4" maxlength="2000" dir="auto"></textarea><small>{{ __('admin.rev_public') }}</small></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.need_review_send') }}</button>
        </form>
    </dialog>
@endsection
