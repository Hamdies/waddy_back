{{-- What customers wrote about riders. Needs $reviews, $stars, $total, $average; $one leaves out the rider's name. --}}
@php
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $drawn = fn (int $stars) => str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
    [$mayOrder, $mayCustomer] = [AdminAccess::can('admin.orders.show'), AdminAccess::can('admin.people.customer')];
@endphp
<div class="wg-reviews">
    <section class="wh-card wg-score">
        <strong>{{ $total ? number_format($average, 1) : '–' }}</strong><span class="wg-stars" aria-hidden="true">{{ $drawn((int) round($average)) }}</span><p>{{ __('panel.reviews_of', ['count' => number_format($total)]) }}</p>
        <ol>@foreach ($stars as $star => $many)<li><span aria-label="{{ __('panel.stars_of', ['count' => $star]) }}">{{ $star }} <i aria-hidden="true">★</i></span><span class="wg-bar" aria-hidden="true"><i style="inline-size:{{ $total ? round(100 * $many / $total) : 0 }}%"></i></span><b>{{ number_format($many) }}</b></li>@endforeach</ol>
    </section>
    <div>
        @if ($reviews->isEmpty())
            <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($total ? 'panel.search_empty' : 'admin.rd_no_reviews') }}</p></section>
        @endif
        <ul class="wg-list">
            @foreach ($reviews as $review)
                @php $who = $review->who ?: __('panel.customer'); @endphp
                <li @class(['wh-card', 'al-hidden' => !$review->status])>
                    <div class="wg-top"><div><h2><bdi>{{ $who }}</bdi>@if (!$review->status) <span class="wm-state">{{ __('admin.rev_is_hidden') }}</span>@endif</h2><p><span class="wg-stars" role="img" aria-label="{{ __('panel.stars_of', ['count' => $review->rating]) }}">{{ $drawn($review->rating) }}</span> {{ StoreOrderBoard::day($review->created_at) }}</p></div>
                        <div class="al-acts"><form action="{{ route('admin.people.riders.reviews.turn', $review->id) }}" data-send @if ($review->status) data-ask="{{ __('admin.rrev_hide_ask') }}" @endif>@csrf<input type="hidden" name="status" value="{{ $review->status ? 0 : 1 }}"><button class="wp-plain">{{ __($review->status ? 'admin.rev_hide' : 'admin.rev_show') }}</button></form></div></div>
                    @if (trim((string) $review->comment) !== '')<p class="wg-words" dir="auto">{{ $review->comment }}</p>@endif
                    @if ($review->photos)<div class="al-photos">@foreach ($review->photos as $photo)<a href="{{ $photo }}" target="_blank" rel="noopener noreferrer"><img src="{{ $photo }}" alt="{{ __('admin.rev_photo') }}" width="72" height="72" loading="lazy"></a>@endforeach</div>@endif
                    <p class="wg-small">@foreach (array_filter([
                        ($one ?? false) ? null : [$review->rider ?: "#$review->delivery_man_id", route('admin.people.rider', [$review->delivery_man_id, 'reviews'])],
                        $review->order_id ? [__('admin.move_order', ['id' => $review->order_id]), $mayOrder ? route('admin.orders.show', $review->order_id) : null] : null,
                        $mayCustomer && $review->user_id ? [__('admin.find_customer'), route('admin.people.customer', $review->user_id)] : null,
                    ]) as [$words, $url])@unless ($loop->first) · @endunless @if ($url)<a class="ap-its" href="{{ $url }}"><bdi>{{ $words }}</bdi></a>@else<bdi>{{ $words }}</bdi>@endif @endforeach</p>
                </li>
            @endforeach
        </ul>
        @include('vendor-views.money._pages', ['list' => $reviews])
    </div>
</div>
