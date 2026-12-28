{{-- Products that wait for Waddy (AD-5): what it is now beside what the store wants. --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreMenuService;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.products.approvals', array_filter($with + ['show' => $show === 'refused' ? $show : null, 'q' => $typed, 'store' => $store]));
    $photo = fn ($copy) => in_array((string) $copy->getRawOriginal('image'), StoreMenuService::NO_PHOTO, true) ? null : $copy->image_full_url;
@endphp
@section('title', __('admin.tab_approvals'))
@include('admin-views.products._files')
@section('content')
    <div class="mo as">
        <div class="ao-head"><h1>{{ $show === 'waiting' && $rows->total() ? trans_choice('admin.items_title', $rows->total(), ['count' => $rows->total()]) : __('admin.tab_approvals') }}</h1></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.items_which') }}">
                    @foreach (['waiting', 'refused'] as $each)<a href="{{ route('admin.products.approvals', $each === 'refused' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.app_$each") }}</a>@endforeach
                </nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'refused')<input type="hidden" name="show" value="refused">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.items_find_waiting') }}" aria-label="{{ __('admin.items_find_waiting') }}"></form>
                @if ($store && $rows->isNotEmpty())
                    <div class="ap-only"><span><b dir="auto">{{ $rows->first()->store->name }}</b><a class="wm-a" href="{{ route('admin.products.approvals') }}">{{ __('admin.items_all_stores') }}</a></span>
                        @if ($show === 'waiting' && $rows->count() > 1)
                            <form action="{{ route('admin.products.decide') }}" data-send data-ask="{{ trans_choice('admin.items_yes_sure', $rows->count(), ['count' => $rows->count()]) }}">@csrf<input type="hidden" name="yes" value="1"><input type="hidden" name="store" value="{{ $store }}">@foreach ($rows as $row)<input type="hidden" name="ids[]" value="{{ $row->id }}">@endforeach<button class="wb-plain">{{ trans_choice('admin.items_yes_all', $rows->count(), ['count' => $rows->count()]) }}</button></form>
                        @endif
                    </div>
                @endif
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.items_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)
                        <li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one->id === $row->id) aria-current="page" @endif>
                            @include('admin-views.stores._logo', ['name' => (string) $row->name, 'logo' => $photo($row)])
                            <span><b dir="auto">{{ $row->name }}</b><small>{{ __($row->item->is_approved ? 'admin.item_change' : 'admin.item_new') }} · <bdi>{{ $row->store->name }}</bdi></small></span></a></li>
                    @endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)
                <div class="mo-one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="ap-name">
                        <header>
                            @include('admin-views.stores._logo', ['name' => (string) $one->name, 'logo' => $photo($one)])
                            <div><h2 id="ap-name" dir="auto">{{ $one->name }}</h2><small>{{ __($detail['new'] ? 'admin.item_new' : 'admin.item_change') }} · <a class="wm-a" href="{{ route('admin.products.store.list', $one->store_id) }}" dir="auto">{{ $one->store->name }}</a> · {{ StoreOrderBoard::day($one->updated_at) }}</small></div>
                        </header>
                        @if ($show === 'refused')<div class="ao-tip mo-hint" data-tone="late">{{ $icon('warn') }}<p><b>{{ __('admin.item_refused') }}</b><span dir="auto">{{ $one->note }}</span></p></div>@endif
                        @if ($same > 1)<p class="ap-same">{{ trans_choice('admin.items_same', $same - 1, ['count' => $same - 1]) }} <a class="wm-a" href="{{ route('admin.products.approvals', ['store' => $one->store_id]) }}">{{ __('admin.items_same_do') }}</a></p>@endif
                        @if ($detail['photosDiffer'])
                            <div @class(['ap-photos', 'ap-new' => $detail['new']])>
                                @foreach ($detail['new'] ? [1 => 'item_wanted'] : [0 => 'item_now', 1 => 'item_wanted'] as $side => $label)
                                    <div><small>{{ __("admin.$label") }}</small><div>@forelse ($detail['photos'][$side] as $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer"><img src="{{ $url }}" alt="{{ __('panel.form_photos') }}" loading="lazy"></a>@empty<span>{{ __('panel.product_no_photo') }}</span>@endforelse</div></div>
                                @endforeach
                            </div>
                        @endif
                        @if ($detail['rows'])
                            <table @class(['ap-diff', 'ap-new' => $detail['new']])>
                                <thead><tr><th scope="col">{{ __('admin.item_what') }}</th>@unless ($detail['new'])<th scope="col">{{ __('admin.item_now') }}</th>@endunless<th scope="col">{{ __('admin.item_wanted') }}</th></tr></thead>
                                <tbody>@foreach ($detail['rows'] as [$label, $was, $wanted])
                                    <tr><th scope="row" dir="auto">{{ $label }}</th>@unless ($detail['new'])<td data-side="{{ __('admin.item_now') }}" dir="auto">{{ $was === '' ? '–' : $was }}</td>@endunless<td data-side="{{ __('admin.item_wanted') }}" dir="auto"><b>{{ $wanted === '' ? '–' : $wanted }}</b></td></tr>
                                @endforeach</tbody>
                            </table>
                        @elseif (!$detail['photosDiffer'])
                            <p class="wm-none">{{ __('admin.item_same') }}</p>
                        @endif
                        @if ($show === 'waiting')
                            <div class="mo-do ao-last">
                                <form action="{{ route('admin.products.decide') }}" data-send>@csrf<input type="hidden" name="yes" value="1"><input type="hidden" name="ids[]" value="{{ $one->id }}"><input type="hidden" name="store" value="{{ $store }}"><button class="wb-go">{{ __('admin.app_yes') }}</button></form>
                                <button type="button" class="wb-plain" data-show="ap-no">{{ __('admin.app_no') }}</button>
                            </div>
                            <form class="wb-ask" id="ap-no" action="{{ route('admin.products.decide') }}" data-send novalidate hidden>
                                @csrf
                                <input type="hidden" name="yes" value="0"><input type="hidden" name="ids[]" value="{{ $one->id }}"><input type="hidden" name="store" value="{{ $store }}">
                                <p>{{ __('admin.item_no_why') }}</p>
                                <label>{{ __('admin.item_reason') }}<select name="reason" data-reason><option value="">{{ __('admin.item_reason_pick') }}</option>@foreach ($reasons as $reason)<option value="{{ $reason }}">{{ __("admin.itemno_$reason") }}</option>@endforeach</select></label>
                                <label>{{ __('admin.item_reason_own') }}<input name="other" maxlength="400" dir="auto" autocomplete="off"></label>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __('admin.app_no') }}</button><button type="button" class="wb-plain" data-show="ap-no">{{ __('panel.cancel') }}</button></div>
                            </form>
                        @endif
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection
