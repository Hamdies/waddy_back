{{-- The products of all stores (AD-5): price, stock and on or off change in the row. Everything else is on the store's own list. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\ProductDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'kind' => $with['kind'], 'zone' => $with['zone'], 'q' => $with['typed'], 'sort' => $sort === 'new' ? null : $sort]);
    $here = fn (array $more) => route('admin.products.index', array_filter($more + $asked));
    $number = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $symbol = \App\CentralLogics\Helpers::currency_symbol();
    $text = collect(['undo', 'undone', 'not_a_price', 'not_a_stock', 'price_done', 'stock_done', 'shown_one', 'hidden_one', 'item_none', 'item_low', 'item_hidden'])->mapWithKeys(fn ($word) => [$word => __("panel.$word")]);
@endphp
@section('title', __('admin.page_products_all'))
@include('admin-views.products._files')
@push('scripts')
    <script type="application/json" id="ap-config">@json(['text' => $text, 'url' => route('admin.products.store.menu.price', ['store' => '-store-'])])</script>
    <script src="{{ asset('public/assets/admin/products/products.js') }}?v={{ @filemtime(public_path('assets/admin/products/products.js')) }}" defer></script>
@endpush
@section('content')
    <div class="mo as">
        <div class="ao-head">
            <h1>{{ __('admin.tab_products') }}</h1>
            <a class="wp-go as-new" href="{{ route('admin.products.pick', ['for' => 'new']) }}">{{ $icon('plus') }}{{ __('admin.page_product_add') }}</a>
        </div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.items_which') }}">
            @foreach ($counts as $show => $count)
                @continue(!$count && $show !== 'all' && $show !== $with['show'])
                <a href="{{ $here(['show' => $show === 'all' ? null : $show, 'page' => null]) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("panel.filter_$show") }} <b>{{ number_format($count) }}</b></a>
            @endforeach
        </nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @if ($with['show'] !== 'all')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.items_find') }}" aria-label="{{ __('admin.items_find') }}"></label>
                <a class="wb-plain mo-chip" href="{{ route('admin.products.pick') }}">{{ $icon('store') }}{{ __('admin.items_one_store') }}</a>
                <select name="kind" aria-label="{{ __('admin.col_kind') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach (['food', 'grocery', 'pets'] as $kind)<option value="{{ $kind }}" @selected($with['kind'] === $kind)>{{ __("admin.kind_$kind") }}</option>@endforeach</select>
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($with['zone'] === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                <select name="sort" aria-label="{{ __('admin.sort') }}">@foreach (ProductDesk::SORTS as $each)<option value="{{ $each === 'new' ? '' : $each }}" @selected($sort === $each)>{{ __("admin.items_sort_$each") }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.products.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.search_empty' : 'panel.list_empty') }}</p>
        @else
            <div class="wp-card ap-list"><table class="wp-table">
                <thead><tr><th>{{ __('panel.col_product') }}</th><th class="wp-number">{{ __('panel.col_price', ['symbol' => $symbol]) }}</th><th class="wp-number">{{ __('panel.col_stock') }}</th><th class="wp-on">{{ __('panel.col_on') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr data-id="{{ $row->id }}" data-store="{{ $row->store_id }}" data-named="{{ $row->name }}" @class(['wp-off' => !$row->status])>
                        <td class="wp-product"><div>
                            <span class="wp-photo" data-tone="{{ $row->id % 4 }}">@if ($row->photo)<img src="{{ $row->photo }}" alt="" width="48" height="48" loading="lazy">@else{{ mb_strtoupper(mb_substr(trim($row->name), 0, 1)) }}@endif</span>
                            <div class="wp-words"><a href="{{ route('admin.products.store.view', ['store' => $row->store_id, 'id' => $row->id]) }}" dir="auto">{{ $row->name }}</a>
                                <small><a class="ap-its" href="{{ route('admin.products.store.list', ['store' => $row->store_id, 'search' => $row->name]) }}" dir="auto">{{ $row->store }}</a> · <span dir="auto">{{ $row->category ?? __('panel.products_other') }}</span><span data-state>@if ($row->state !== 'on') · <span class="{{ $row->state === 'none' ? 'wp-bad' : 'wp-warm' }}">{{ __("panel.item_$row->state") }}</span>@endif</span></small></div>
                        </div></td>
                        @if ($row->sizes)
                            <td class="wp-number ap-sizes" @if ($row->counted) colspan="2" @endif><a class="wp-link" href="{{ route('admin.products.store.edit', ['store' => $row->store_id, 'id' => $row->id]) }}">{{ trans_choice('admin.items_sizes', $row->sizes, ['count' => $row->sizes]) }}</a></td>
                            @unless ($row->counted)<td class="wp-number"></td>@endunless
                        @else
                            <td class="wp-number"><label class="wp-tag"><span>{{ $symbol }}</span><input type="text" inputmode="decimal" maxlength="15" autocomplete="off" value="{{ $number($row->price) }}" data-field="price" aria-label="{{ __('panel.item_price_of', ['name' => $row->name]) }}"></label></td>
                            <td class="wp-number">@if ($row->counted)<label class="wp-tag"><span>{{ __('panel.col_stock') }}</span><input type="text" inputmode="numeric" maxlength="13" autocomplete="off" value="{{ (int) $row->stock }}" data-field="stock" aria-label="{{ __('panel.item_stock_of', ['name' => $row->name]) }}"></label>@endif</td>
                        @endif
                        <td class="wp-on"><label class="wp-switch"><input type="checkbox" role="switch" data-field="on" @checked($row->status) aria-label="{{ __('panel.item_on_of', ['name' => $row->name]) }}"><i></i></label></td>
                    </tr>
                @endforeach</tbody>
            </table></div>
            @include('vendor-views.money._pages', ['list' => $rows])
        @endif
    </div>
@endsection
