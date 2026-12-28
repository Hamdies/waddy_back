{{-- The Products page and the stock count (RD-3). products.js fills the list. --}}
@extends(\App\Support\ActingStore::layout())

@php
    use App\CentralLogics\Helpers;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $symbol = Helpers::currency_symbol();
    $title = __($counting ? 'panel.count_title' : 'panel.products_title');
    $filters = $counting ? ['all', 'low', 'ran_out'] : ($showStock ? ['all', 'low', 'ran_out', 'hidden', 'unsold', 'no_photo'] : ['all', 'hidden', 'unsold', 'no_photo']);
    $canAdd = !$whyNoAdd;
    $address = fn ($name) => \App\Support\ActingStore::route($name, ['id' => '-id-']);
    $words = ['products_all_categories', 'products_other', 'item_low', 'item_none', 'item_hidden', 'item_back', 'item_choices', 'item_choices_do', 'item_price_of', 'item_stock_of', 'item_on_of', 'item_select', 'item_more', 'item_rename_of',
        'item_rename', 'item_copy', 'item_recommend', 'item_recommend_off', 'item_edit', 'item_view', 'item_delete', 'item_delete_ask', 'item_deleted', 'item_name_waddy', 'item_recommended', 'price_done', 'name_done', 'stock_done', 'saved_waiting',
        'not_a_price', 'not_a_stock', 'hide_title', 'hide_2h', 'hide_today', 'hide_manual', 'hidden_one', 'shown_one', 'hidden_many', 'shown_many', 'undo', 'undone', 'selected', 'select_page', 'select_all', 'bulk_apply', 'bulk_working',
        'prices_done', 'prices_left', 'prices_waiting', 'prices_last', 'prices_back', 'list_changed', 'list_empty', 'list_not_found', 'list_add_barcode', 'list_none', 'list_failed', 'list_retry', 'list_range', 'list_page', 'list_before', 'list_next',
        'filter_unsold_about', 'filter_no_photo_about', 'filter_no_photo_none', 'photos_do', 'photos_same', 'photos_save', 'photos_done', 'comma',
        'add_title', 'add_copy_title', 'add_barcode_about', 'add_barcode_wrong', 'add_barcode_new', 'add_barcode_mine', 'add_done', 'add_waiting', 'add_required', 'add_photo_do', 'add_photo_change', 'add_photo_wrong', 'add_photo_required',
        'count_was', 'count_now', 'count_nothing', 'count_save', 'count_saving', 'count_saved', 'count_failed', 'count_gone', 'count_kept', 'count_zero'];
    $config = [
        'counting' => $counting, 'store' => $store->id, 'stock' => $showStock, 'add' => $canAdd, 'whyNoAdd' => $whyNoAdd ? __("panel.$whyNoAdd") : null, 'photoNeeded' => $type !== 'food', 'last' => $lastPrices,
        'locale' => app()->getLocale() === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', 'timezone' => config('app.timezone'),
        'urls' => [
            'summary' => \App\Support\ActingStore::route('menu.summary'), 'items' => \App\Support\ActingStore::route('menu.items'), 'more' => \App\Support\ActingStore::route('menu.more'), 'status' => \App\Support\ActingStore::route('menu.status'),
            'stock' => \App\Support\ActingStore::route('menu.stock'), 'low' => \App\Support\ActingStore::route('menu.low-alert'), 'recommended' => \App\Support\ActingStore::route('menu.recommended'),
            'price' => \App\Support\ActingStore::route('menu.price'), 'prices' => \App\Support\ActingStore::route('menu.prices'), 'undo' => \App\Support\ActingStore::route('menu.prices.undo'), 'name' => \App\Support\ActingStore::route('menu.name'), 'choices' => \App\Support\ActingStore::route('menu.choices'),
            'known' => \App\Support\ActingStore::route('menu.known'), 'source' => \App\Support\ActingStore::route('menu.source'), 'save' => \App\Support\ActingStore::route('menu.add'), 'photos' => \App\Support\ActingStore::route('menu.photos'),
            'view' => $address('view'), 'edit' => $address('edit'), 'delete' => $address('delete'),
        ],
        'text' => collect($words)->mapWithKeys(fn ($key) => [$key => __("panel.$key")]),
    ];
@endphp

@section('title', $title)

@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('products.css') }}">
@endpush

@push('scripts')
    <script type="application/json" id="wp-config">@json($config)</script>
    @if ($counting)
        <script src="{{ VendorDesign::asset('stock-count.js') }}" defer></script>
    @elseif ($canAdd)
        <script src="{{ VendorDesign::asset('product-add.js') }}" defer></script>
    @endif
    <script src="{{ VendorDesign::asset('products.js') }}" defer></script>
@endpush

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head">
        <h1>{{ $title }}</h1>
        @if ($counting)
            <label class="wp-low">{{ __('panel.count_low') }} <input type="text" inputmode="numeric" id="count_low" autocomplete="off"></label>
        @else
            <button type="button" class="wp-go" id="wp-add-open">{{ $icon('plus') }}{{ __('panel.add_title') }}</button>
        @endif
    </div>

    <p class="wp-note" id="wp-feed" hidden>{{ __('panel.feed_note') }}</p>
    @if ($counting)
        <p class="wp-about">{{ __('panel.count_help') }}</p>
        <p class="wp-note" id="count_kept" hidden><span></span><button type="button">{{ __('panel.count_forget') }}</button></p>
    @endif

    <div class="wp-tools">
        <label class="wp-search">{{ $icon('search') }}<input type="search" id="wp-search" maxlength="255" autocomplete="off" placeholder="{{ __('panel.products_find') }}" aria-label="{{ __('panel.products_find') }}"></label>
        <select id="wp-category" aria-label="{{ __('panel.products_category') }}"><option value="">{{ __('panel.products_all_categories') }}</option></select>
        @if ($showVeg)
            <select id="wp-type" aria-label="{{ __('panel.products_type') }}">
                <option value="all">{{ __('panel.products_any') }}</option>
                <option value="veg">{{ __('panel.products_veg') }}</option>
                <option value="non_veg">{{ __('panel.products_non_veg') }}</option>
            </select>
        @endif
        <div class="wp-chips" id="wp-filters" role="group" aria-label="{{ __('panel.products_filter') }}">
            @foreach ($filters as $filter)
                <button type="button" data-filter="{{ $filter }}" @if (in_array($filter, ['unsold', 'no_photo'], true)) hidden @endif>{{ __("panel.filter_$filter") }} <b></b></button>
            @endforeach
        </div>
    </div>

    <p class="wp-note wp-calm" id="wp-tip" hidden><span></span><button type="button" hidden></button></p>
    <p class="wp-note wp-calm" id="wp-last" hidden><span></span><button type="button" data-undo>{{ __('panel.undo') }}</button><button type="button" class="wp-x" data-keep aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></p>

    @unless ($counting)
        <div class="wp-bulk" id="wp-bulk" hidden>
            <b id="wp-selected" role="status"></b>
            <button type="button" class="wp-link" id="wp-everything"></button>
            <form class="wp-percent" id="wp-percent">
                <span>{{ __('panel.bulk_price') }}</span>
                @foreach ([-10, -5, 5, 10] as $percent)
                    <button type="button" data-percent="{{ $percent }}" aria-pressed="false"><bdi dir="ltr">{{ $percent > 0 ? '+' : '−' }}{{ abs($percent) }}%</bdi></button>
                @endforeach
                <label><input type="text" maxlength="4" autocomplete="off" aria-label="{{ __('panel.bulk_percent') }}">%</label>
                <button class="wp-go" hidden></button>
            </form>
            <button type="button" class="wp-plain" id="wp-show" hidden>{{ __('panel.bulk_show') }}</button>
            <button type="button" class="wp-plain" id="wp-hide" aria-haspopup="menu" hidden>{{ __('panel.bulk_hide') }}</button>
            <button type="button" class="wp-x" id="wp-clear" aria-label="{{ __('panel.select_none') }}">{{ $icon('close') }}</button>
        </div>
    @endunless

    <div class="wp-card" id="wp-card">
        <table class="wp-table {{ $counting ? 'wp-counting' : '' }}">
            <thead>
                <tr>
                    @unless ($counting)<th class="wp-check"><label><input type="checkbox" id="wp-page"><span class="wp-said">{{ __('panel.select_page') }}</span></label></th>@endunless
                    <th>{{ __('panel.col_product') }}</th>
                    <th class="wp-number">{{ __('panel.col_price', ['symbol' => $symbol]) }}</th>
                    @if ($showStock)<th class="wp-number">{{ __($counting ? 'panel.count_shelf' : 'panel.col_stock') }}</th>@endif
                    @unless ($counting)
                        <th class="wp-on">{{ __('panel.col_on') }}</th>
                        <th class="wp-more"><span class="wp-said">{{ __('panel.col_more') }}</span></th>
                    @endunless
                </tr>
            </thead>
            <tbody id="wp-rows"></tbody>
        </table>
        <div class="wp-empty" id="wp-empty" hidden><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p></p><button type="button" class="wp-go" hidden></button></div>
    </div>
    <nav class="wp-pages" id="wp-pages" aria-label="{{ __('panel.list_pages') }}" hidden></nav>

    <template id="wp-row">
        <tr>
            @unless ($counting)<td class="wp-check"><label><input type="checkbox" data-check></label></td>@endunless
            <td class="wp-product"><div>
                <span class="wp-photo" data-photo></span>
                <div class="wp-words">@if ($counting)<b data-name></b>@else<button type="button" data-name></button>@endif<small data-about></small></div>
            </div></td>
            @if ($counting)
                <td class="wp-number" data-price></td>
                <td class="wp-number wp-shelf">
                    <div data-count>
                        <button type="button" data-step="-1" tabindex="-1" aria-label="{{ __('panel.count_less') }}">−</button>
                        <input type="text" inputmode="numeric" maxlength="13" autocomplete="off">
                        <button type="button" data-step="1" tabindex="-1" aria-label="{{ __('panel.count_more') }}">+</button>
                    </div>
                    <button type="button" class="wp-link" data-choices></button>
                    <small data-count-note></small>
                </td>
            @else
                <td class="wp-number"><label class="wp-tag"><span>{{ $symbol }}</span><input type="text" inputmode="decimal" maxlength="15" autocomplete="off" data-price></label><span class="wp-new" data-new hidden></span></td>
                @if ($showStock)<td class="wp-number"><label class="wp-tag"><span>{{ __('panel.col_stock') }}</span><input type="text" inputmode="numeric" maxlength="13" autocomplete="off" data-stock></label></td>@endif
                <td class="wp-on"><label class="wp-switch"><input type="checkbox" role="switch" data-on><i></i></label></td>
                <td class="wp-more"><button type="button" class="wp-x" aria-haspopup="menu" data-more>{{ $icon('more') }}</button></td>
            @endif
        </tr>
    </template>

    <div class="wp-menu" id="wp-menu" role="menu" hidden></div>

    <dialog class="wd-dialog wp-dialog" id="wp-choices" aria-labelledby="wp-choices-title">
        <form>
            <header><h2 id="wp-choices-title"></h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wp-choice wp-choice-head"><span></span><span>{{ __('panel.col_price', ['symbol' => $symbol]) }}</span>@if ($showStock)<span>{{ __('panel.col_stock') }}</span>@endif</div>
            <div id="wp-choice-rows"></div>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.add_save') }}</button>
        </form>
    </dialog>

    @if ($counting)
        <div class="wp-bar"><span id="count_status" role="status">{{ __('panel.count_zero') }}</span><button type="button" class="wp-go" id="count_save" disabled>{{ __('panel.count_nothing') }}</button></div>
    @else
        <dialog class="wd-dialog wp-dialog" id="wp-photos" aria-labelledby="wp-photos-title">
            <form>
                <header><h2 id="wp-photos-title">{{ __('panel.photos_title') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
                <p class="wp-about">{{ __('panel.photos_about') }}</p>
                <div id="wp-photo-rows"></div>
                <button class="wp-go"></button>
            </form>
        </dialog>
        @if ($canAdd)
            @include('vendor-views.product.partials._add')
        @endif
    @endif
@endsection
