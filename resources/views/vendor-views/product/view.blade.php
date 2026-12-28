{{-- One product: what customers see, its numbers and its reviews (RD-7). --}}
@extends(\App\Support\ActingStore::layout())

@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $money = fn ($value) => \App\CentralLogics\Helpers::format_currency($value);
    $drawn = fn (int $stars) => str_repeat('★', max(0, min(5, $stars))) . str_repeat('☆', 5 - max(0, min(5, $stars)));
    $off = $product->discount > 0 ? ($product->discount_type === 'amount' ? (float) $product->discount : $product->price * $product->discount / 100) : 0;
    $comma = app()->getLocale() === 'ar' ? '، ' : ', ';
    $stock = $form->has('stock');
    $yes = array_filter(['veg' => $start['veg'] && $form->has('veg_non_veg') ? __('panel.add_veg') : null] + array_combine($form->ticks(), array_map(fn ($tick) => $start[$tick] ? __("panel.form_$tick") : null, $form->ticks())));
    $facts = array_filter([
        'add_category' => $product->category ? collect([$product->category->parent?->name, $product->category->name])->filter()->join(' › ') : null,
        'add_barcode' => $start['barcode'],
        'add_unit' => $form->has('unit') ? $product->unit?->unit : null,
        'add_max' => $start['max'],
        'form_hours' => $form->has('item_available_time') && "$start[from]-$start[to]" !== '00:00-23:59' ? \App\Support\StoreWords::hours(['from' => $start['from'], 'to' => $start['to']]) : null,
        'form_generic' => $start['generic_name'],
        'form_brand' => $brand,
        'form_nutritions' => implode($comma, $start['nutritions']), 'form_allergies' => implode($comma, $start['allergies']), 'form_tags' => implode($comma, $start['tags']),
        'add_taxes' => $productWiseTax ? $product->taxVats->map(fn ($one) => $one->tax ? "{$one->tax->name} (" . (float) $one->tax->tax_rate . '%)' : null)->filter()->join($comma) : null,
        'form_also' => implode($comma, $yes),
    ], fn ($value) => $value !== null && $value !== '');
@endphp

@section('title', $product->name)

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head">
        <h1 dir="auto">{{ $product->name }}</h1>
        <a class="wp-plain" href="{{ \App\Support\ActingStore::route('list', ['search' => $product->name]) }}">{{ __('panel.product_in_list') }}</a>
        <a class="wp-go" href="{{ \App\Support\ActingStore::route('edit', $product->id) }}">{{ $icon('edit') }}{{ __('panel.edit') }}</a>
    </div>
    @if ($waiting)<p class="pf-note"><b>{{ __($product->is_approved ? 'panel.approval_change' : 'panel.approval_new') }}</b><a class="wm-a" href="{{ \App\Support\ActingStore::route('pending_item_list') }}">{{ __('panel.items_pending') }}</a></p>@endif

    <div class="pv">
        <section class="wh-card ws-card pv-look">
            @if ($start['image'])<img class="pv-photo" src="{{ $start['image'] }}" alt="" width="320" height="320">@else<span class="pv-photo pv-none">{{ $icon('camera') }}{{ __('panel.product_no_photo') }}</span>@endif
            @if ($start['images'])<div class="pf-pictures">@foreach ($start['images'] as $picture)<span class="pf-shot"><img src="{{ $picture['url'] }}" alt="" loading="lazy"></span>@endforeach</div>@endif
        </section>
        <div class="pv-rest">
            <div class="wm-tiles">
                <section class="wh-card wh-today"><h2>{{ __('panel.product_price') }}</h2><strong>{{ $money($product->price - $off) }}</strong><small>@if ($off > 0)<s>{{ $money($product->price) }}</s>@elseif ($start['variants']) {{ __('panel.product_from') }} @endif</small></section>
                @if ($stock)<section class="wh-card"><h2>{{ __('panel.add_stock') }}</h2><strong>{{ number_format((int) $product->stock) }}</strong></section>@endif
                <section class="wh-card"><h2>{{ __('panel.product_sold') }}</h2><strong>{{ number_format($sold) }}</strong><small>{{ __('panel.product_sold_days') }}</small></section>
                <section class="wh-card"><h2>{{ __('panel.reviews') }}</h2><strong>{{ $reviews->total() ? number_format($average, 1) : '–' }}</strong><small>{{ __('panel.reviews_of', ['count' => number_format($reviews->total())]) }}</small></section>
            </div>
            <section class="wh-card ws-card">
                <div class="wg-top"><h2>{{ __('panel.product_about') }}</h2><span class="wm-state" data-state="{{ $product->status ? 'paid' : 'quiet' }}">{{ __($product->status ? 'panel.product_on' : 'panel.product_off') }}</span></div>
                @if ($start['description'] !== '')<p class="wg-words pv-text" dir="auto">{{ $start['description'] }}</p>@endif
                <dl class="wm-sum pv-facts">@foreach ($facts as $label => $value)<div><dt>{{ __("panel.$label") }}</dt><dd dir="auto">{{ $value }}</dd></div>@endforeach</dl>
            </section>
            @if ($start['variants'])
                <section class="wh-card ws-card"><h2>{{ __('panel.form_choices') }}</h2>
                    <dl class="wm-sum pv-facts">@foreach ($start['variants'] as $one)<div><dt dir="auto">{{ $one['type'] }}</dt><dd><bdi>{{ $money($one['price']) }}</bdi>@if ($stock) · <bdi>{{ __('panel.product_left', ['count' => number_format($one['stock'])]) }}</bdi>@endif</dd></div>@endforeach</dl>
                </section>
            @endif
            @foreach ($start['options'] as $option)
                <section class="wh-card ws-card"><div><h2 dir="auto">{{ $option['name'] }}</h2><p class="wg-small">{{ __(($option['type'] ?? '') === 'multi' ? 'panel.form_option_many' : 'panel.form_option_one') }}@if (($option['required'] ?? '') === 'on') · {{ __('panel.form_option_must') }}@endif</p></div>
                    <dl class="wm-sum pv-facts">@foreach ($option['values'] as $value)<div><dt dir="auto">{{ $value['label'] ?? '' }}</dt><dd>{{ (float) ($value['optionPrice'] ?? 0) ? '+ ' . $money($value['optionPrice']) : __('panel.product_free') }}</dd></div>@endforeach</dl>
                </section>
            @endforeach
            @if ($addons->isNotEmpty())
                <section class="wh-card ws-card"><h2>{{ __('panel.form_addons') }}</h2><dl class="wm-sum pv-facts">@foreach ($addons as $addon)<div><dt dir="auto">{{ $addon->name }}</dt><dd>{{ $money($addon->price) }}</dd></div>@endforeach</dl></section>
            @endif
        </div>
    </div>

    @if ($reviews->isNotEmpty())
        <section class="wg-ideas" id="reviews"><h2>{{ __('panel.reviews') }}</h2>
            <ul class="wg-list">
                @foreach ($reviews as $review)
                    <li class="wh-card">
                        <div class="wg-top"><div><h2><bdi>{{ trim("{$review->customer?->f_name} {$review->customer?->l_name}") ?: __('panel.customer') }}</bdi></h2><p><span class="wg-stars" role="img" aria-label="{{ __('panel.stars_of', ['count' => (int) $review->rating]) }}">{{ $drawn((int) $review->rating) }}</span> {{ StoreOrderBoard::day($review->created_at) }}</p></div></div>
                        @if (trim((string) $review->comment) !== '')<p class="wg-words" dir="auto">{{ $review->comment }}</p>@endif
                        @if (trim((string) $review->reply) !== '')<div class="wg-answer"><b>{{ __('panel.review_yours') }}</b><p dir="auto">{{ $review->reply }}</p></div>@endif
                    </li>
                @endforeach
            </ul>
            @include('vendor-views.money._pages', ['list' => $reviews])
            @if ($canReviews)<a class="wp-link" href="{{ route('vendor.reviews') }}">{{ __('panel.product_answer') }}</a>@endif
        </section>
    @endif
@endsection
