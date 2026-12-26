<div class="wd-row">
    <h2>{{ __('panel.best_sellers') }}</h2>
    <a class="wd-more" href="{{ route('vendor.item.list') }}">{{ __('panel.see_all') }}</a>
</div>
@if (count($top_sell))
    <ul class="wd-goods">
        @foreach ($top_sell as $item)
            <li><a href="{{ route('vendor.item.view', [$item['id']]) }}">
                <img class="onerror-image" src="{{ $item['image_full_url'] }}" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="" loading="lazy">
                <span>{{ $item['name'] }}</span>
                <small>{{ __('panel.sold', ['count' => number_format($item['order_count'])]) }}</small>
            </a></li>
        @endforeach
    </ul>
@else
    <div class="empty--data"><h5>{{ __('panel.best_sellers_none') }}</h5></div>
@endif
