{{-- The price and stock files of one store (AD-5): upload, products to match, the rules, the last files. --}}
@extends('layouts.admin.next')
@php
    use App\CentralLogics\Helpers;
    use App\Models\StoreFeed;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $tz = \App\Support\AppClock::timezone();
    $say = fn (string $text) => translate("messages.feed_$text");
    $choices = ['mode' => ['mode', array_combine(StoreFeed::MODES, ['mode_off', 'mode_test', 'mode_live'])], 'stock_type' => ['stock_type', array_combine(StoreFeed::STOCK_TYPES, ['stock_quantity', 'stock_yes_no'])],
        'till_timing' => ['till_timing', array_combine(StoreFeed::TILL_TIMINGS, ['till_packing', 'till_pickup', 'till_end_of_day'])]];
@endphp
@section('title', $feed->store->name)
@include('admin-views.products._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">
@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head"><div><h1><bdi>{{ $feed->store->name }}</bdi></h1><p class="al-about">{{ $say('title') }} · {{ $say("mode_$feed->mode") }}</p></div></div>
        <div class="ws-two">
            <div class="ws-grid">
                <section class="wh-card ws-card"><h2>{{ $say('upload') }}</h2>
                    <form class="al-send" action="{{ route('admin.item.feeds.upload', $feed->id) }}" data-send>
                        @csrf
                        <label class="pu-file">{{ $icon('doc') }}<b data-file-name data-first="{{ __('panel.upload_choose') }}">{{ __('panel.upload_choose') }}</b><small dir="ltr">.xlsx, .csv</small><input type="file" name="file" accept=".xlsx,.csv" onchange="const name=this.parentElement.querySelector('[data-file-name]');name.textContent=this.files[0]?.name??name.dataset.first"></label>
                        <p class="wp-wrong" role="alert" hidden></p>
                        <button class="wp-go">{{ $say('upload') }}</button>
                    </form>
                </section>
                <section class="wh-card ws-card"><h2>{{ $say('files') }}</h2>
                    @forelse ($files as $file)
                        <div class="ws-row"><p><b><a class="wm-a" href="{{ route('admin.item.feeds.file', [$feed->id, $file->id]) }}"><bdi>{{ $file->original_name }}</bdi></a></b><small>@if ($file->snapshot_at){{ $say('file_time') }} <bdi>{{ $file->snapshot_at->copy()->setTimezone($tz)->format('Y-m-d H:i') }}</bdi>@endif @isset($file->counts['changed']) · {{ $say('count_changed') }}: {{ number_format($file->counts['changed']) }}@endisset @if ($file->message) · {{ $file->message }}@endif</small></p>@include('admin-views.store-feed._status', ['status' => $file->status])</div>
                    @empty
                        <p class="wg-small">{{ __('admin.feed_no_files') }}</p>
                    @endforelse
                </section>
            </div>
            <section class="wh-card ws-card"><h2>{{ $say('settings') }}</h2>
                <form class="al-send" action="{{ route('admin.item.feeds.update', $feed->id) }}" data-send novalidate>
                    @csrf
                    @foreach ($choices as $field => [$label, $options])<label class="wm-field"><span>{{ $say($label) }}</span><select name="{{ $field }}">@foreach ($options as $value => $text)<option value="{{ $value }}" @selected($feed->$field === $value)>{{ $say($text) }}</option>@endforeach</select></label>@endforeach
                    <label class="wm-field"><span>{{ $say('store_no') }}</span><input name="external_store_no" value="{{ $feed->external_store_no }}" maxlength="50" autocomplete="off"><small>{{ $say('store_no_hint') }}</small></label>
                    @foreach (['stock_buffer' => 'buffer', 'yes_stock' => 'yes_stock', 'max_price_change' => 'max_change'] as $field => $label)<label class="wm-field"><span>{{ $say($label) }}</span><input name="{{ $field }}" value="{{ $feed->$field }}" inputmode="numeric" maxlength="4" autocomplete="off"></label>@endforeach
                    <label class="wg-check"><input type="checkbox" name="is_full_list" value="1" @checked($feed->is_full_list)><span>{{ $say('full_list') }}</span></label>
                    <p class="wg-small">{{ $say('offer_note') }}</p>
                    <p class="wp-wrong" role="alert" hidden></p>
                    <button class="wp-go">{{ __('panel.save') }}</button>
                </form>
            </section>
        </div>
        @if ($products->total())
            <section class="wh-card ws-card al-gap" id="match"><h2>{{ $say('to_review') }} ({{ number_format($products->total()) }})</h2><p class="wg-small">{{ $say('review_hint') }}</p>
                @foreach ($products as $product)
                    <div class="ws-row al-match"><p><b><bdi>{{ $product->name }}</bdi></b><small><bdi>{{ $product->barcode }}</bdi> · <bdi>{{ Helpers::format_currency($product->last_price) }}</bdi></small></p>
                        <form action="{{ route('admin.item.feeds.match', [$feed->id, $product->id]) }}" data-send>
                            @csrf
                            <select name="choice" aria-label="{{ $say('match') }}: {{ $product->name }}"><option value="">{{ __('admin.feed_choose') }}</option>
                                @foreach (['item' => ['already_listed', $product->item_suggestions], 'catalog' => ['from_catalogue', $product->catalog_suggestions]] as $type => [$label, $options])@if ($options->isNotEmpty())<optgroup label="{{ $say($label) }}">@foreach ($options as $option)<option value="{{ $type }}:{{ $option['id'] }}">{{ $option['name'] }}</option>@endforeach</optgroup>@endif @endforeach
                                <option value="ignore">{{ $say('ignore') }}</option></select>
                            <input name="item_id" inputmode="numeric" maxlength="12" autocomplete="off" placeholder="{{ $say('or_item_id') }}" aria-label="{{ $say('or_item_id') }}">
                            <button class="wp-plain">{{ $say('match') }}</button>
                        </form></div>
                @endforeach
                @include('vendor-views.money._pages', ['list' => $products])
            </section>
        @endif
    </div>
@endsection
