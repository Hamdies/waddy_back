<div class="wd-row">
    <h2>{{ __('panel.best_rated') }}</h2>
    <a class="wd-more" href="{{ route('vendor.item.list') }}">{{ __('panel.see_all') }}</a>
</div>
@if (count($most_rated_items))
    <ul class="wd-goods">
        @foreach ($most_rated_items as $item)
            <li><a href="{{ route('vendor.item.view', [$item['id']]) }}">
                <img class="onerror-image" src="{{ $item['image_full_url'] }}" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="" loading="lazy">
                <span>{{ $item['name'] }}</span>
                <small><i class="tio-star"></i> {{ round($item['avg_rating'], 1) }} ({{ $item['rating_count'] }})</small>
            </a></li>
        @endforeach
    </ul>
@else
    <div class="empty--data"><h5>{{ __('panel.best_rated_none') }}</h5></div>
@endif
