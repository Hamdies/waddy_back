{{-- Discount codes: Waddy's own, the stores', and the rewards made for one customer (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\CouponDeskController;
    use App\Services\AdminPanel\OfferDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = fn ($amount) => StoreOrderBoard::money(round($amount));
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet', 'full' => 'quiet'];
    $asked = array_filter(['show' => $with['show'] === 'now' ? null : $with['show'], 'kind' => $with['kind'], 'q' => $with['typed']]);
    $word = fn ($coupon, $language) => (string) $coupon->translations->where('key', 'title')->firstWhere('locale', $language)?->value;
    $some = fn ($value) => $value > 0 ? OfferDesk::plain($value) : '';
    $row = fn ($id, $names) => ['id' => $id, 'text' => $names[$id] ?? "#$id"];
    $spot = $mine ? 'zones' : 'all';
@endphp
@section('title', __('admin.page_coupons_all'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.tab_coupons') }}</h1><p class="al-about">{{ __('admin.coupons_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="gr-coupon" data-fill="{}" data-code @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('panel.coupon_new') }}</button>
        </div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.tab_coupons') }}">
            @foreach ($counts as $show => $count)
                @continue(!$count && $show !== 'now' && $show !== $with['show'])
                <a href="{{ route('admin.grow.coupons', array_filter(['show' => $show === 'now' ? null : $show, 'kind' => $with['kind']])) }}" @if ($show === $with['show'] && $with['typed'] === '') aria-current="page" @endif>{{ __("admin.coupons_$show") }} <b>{{ number_format($count) }}</b></a>
            @endforeach
        </nav>
        <div class="mo-filter"><form data-filter role="search">
            @if ($with['show'] !== 'now')<input type="hidden" name="show" value="{{ $with['show'] }}">@endif
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('panel.coupon_find') }}" aria-label="{{ __('panel.coupon_find') }}"></label>
            <select name="kind" aria-label="{{ __('admin.col_kind') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach (['food', 'grocery', 'pets'] as $kind)<option value="{{ $kind }}" @selected($with['kind'] === $kind)>{{ __("admin.kind_$kind") }}</option>@endforeach</select>
            <a class="wb-plain mo-chip" href="{{ route('admin.grow.coupons.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
        </form></div>
        @if ($with['show'] === 'rewards' && $with['typed'] === '')<p class="wp-about">{{ __('admin.coupons_rewards_about') }}</p>@endif
        @if ($with['show'] === 'stores' && $with['typed'] === '')<p class="wp-about">{{ __('admin.coupons_stores_about') }}</p>@endif
        @if ($coupons->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($with['typed'] !== '' ? 'panel.coupon_none_found' : 'panel.coupon_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table gr-coupons">
                <thead><tr><th scope="col">{{ __('panel.coupon_code') }}</th><th scope="col">{{ __('panel.coupon_gives') }}</th><th scope="col">{{ __('admin.offer_for') }}</th><th scope="col" class="wm-end">{{ __('panel.coupon_used') }}</th><th scope="col" class="wm-end">{{ __('panel.offer_sales') }}</th><th scope="col">{{ __('admin.col_state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($coupons as $coupon)
                    @php
                        $kind = OfferWords::couponKind($coupon);
                        $state = OfferWords::couponState($coupon);
                        $sold = $sales[mb_strtoupper((string) $coupon->code)] ?? null;
                        $reward = in_array($coupon->id, $rewards, true);
                        $theirs = $coupon->created_by === 'vendor';
                        $may = OfferDesk::mayChange($coupon, $reward);
                        $customers = OfferDesk::customers($coupon);
                        $fill = $may ? ['code' => $coupon->code, 'kind' => $kind, 'discount' => $some($coupon->discount), 'max_discount' => $some($coupon->max_discount), 'min_purchase' => $some($coupon->min_purchase), 'where' => OfferDesk::where($coupon), 'module' => (string) $coupon->module_id,
                            'start_date' => substr((string) $coupon->start_date, 0, 10), 'expire_date' => substr((string) $coupon->expire_date, 0, 10), 'limit' => $coupon->limit ?: '', 'total_limit' => $coupon->total_limit ?: '', 'title_en' => $word($coupon, 'en') ?: (string) $coupon->getRawOriginal('title'), 'title_ar' => $word($coupon, 'ar')] : [];
                        $picks = $may ? ['stores' => $coupon->coupon_type === 'store_wise' ? array_map(fn ($id) => $row($id, $names['stores']), OfferDesk::places($coupon)) : [], 'customers' => array_map(fn ($id) => $row($id, $names['customers']), $customers)] : [];
                    @endphp
                    <tr>
                        <td><button type="button" class="wg-code" data-copy="{{ $coupon->code }}" data-said="{{ __('panel.coupon_copied', ['code' => $coupon->code]) }}" title="{{ __('panel.coupon_copy') }}"><bdi>{{ $coupon->code }}</bdi></button></td>
                        <td data-label="{{ __('panel.coupon_gives') }}"><span><b>{{ OfferWords::title($kind, (float) $coupon->discount) }}</b><small>{{ OfferWords::conditions($kind, (float) $coupon->min_purchase, (float) $coupon->max_discount) }}</small></span></td>
                        <td class="gr-for" data-label="{{ __('admin.offer_for') }}"><span>{{ OfferDesk::audience($coupon, $names, $theirs ? ($coupon->store?->name ?? '–') : null) }}@if ($coupon->limit && !$reward && $coupon->coupon_type !== 'first_order')<small>{{ trans_choice('admin.offer_each', $coupon->limit, ['count' => $coupon->limit]) }}</small>@endif</span></td>
                        <td class="wm-end" data-label="{{ __('panel.coupon_used') }}">{{ $coupon->total_limit ? __('panel.coupon_used_of', ['count' => number_format($coupon->total_uses), 'total' => number_format($coupon->total_limit)]) : number_format((int) $coupon->total_uses) }}</td>
                        <td class="wm-end" data-label="{{ __('panel.offer_sales') }}"><span>{{ $sold ? $cash($sold->sales) : '–' }}@if ($cost = CouponDeskController::cost($coupon, $sold))<small>{{ __($theirs ? 'admin.offer_cost_them' : 'admin.offer_cost_us', ['amount' => $cash($cost)]) }}</small>@endif</span></td>
                        <td data-label="{{ __('admin.col_state') }}"><span><span class="wm-state" data-state="{{ $tone[$state] ?? '' }}">{{ __("panel.offer_state_$state") }}</span><small>{{ $state === 'soon' ? __('admin.offer_from_day', ['date' => OfferWords::day((string) $coupon->start_date)]) : ($coupon->expire_date ? __('panel.coupon_until', ['date' => OfferWords::day((string) $coupon->expire_date)]) : '') }}</small></span></td>
                        <td><div class="wg-acts">
                            @if (in_array($state, ['live', 'soon', 'paused'], true) && OfferDesk::mayTurn($coupon, $reward))@include('vendor-views.grow._switch', ['url' => route('admin.grow.coupons.turn', $coupon->id), 'on' => (bool) $coupon->status, 'label' => __('panel.coupon_switch', ['code' => $coupon->code])])@endif
                            @if ($may)
                                <button type="button" class="wp-link" data-open="gr-coupon" data-fill="{{ json_encode($fill) }}" data-picks="{{ json_encode($picks) }}" data-ticks="{{ json_encode($coupon->coupon_type === 'zone_wise' ? OfferDesk::places($coupon) : []) }}" data-action="{{ route('admin.grow.coupons.save', $coupon->id) }}" data-title="{{ __('panel.coupon_edit', ['code' => $coupon->code]) }}">{{ __('panel.edit') }}</button>
                                <form action="{{ route('admin.grow.coupons.drop', $coupon->id) }}" data-send data-ask="{{ __('panel.coupon_delete_ask', ['code' => $coupon->code]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                            @elseif ($mine && !$theirs && !$reward)
                                <span class="gr-own">{{ __('admin.offer_all_zones') }}</span>
                            @endif
                        </div></td>
                    </tr>
                @endforeach</tbody></table>
                @include('vendor-views.money._pages', ['list' => $coupons])
            </section>
        @endif
    </div>

    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-coupon" aria-labelledby="gr-coupon-title">
        <form action="{{ route('admin.grow.coupons.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-coupon-title">{{ __('panel.coupon_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('panel.coupon_code') }}</span><span class="wg-code-field"><input name="code" maxlength="100" autocomplete="off" autocapitalize="characters" spellcheck="false" dir="ltr"><button type="button" class="wp-plain" data-make="{{ route('admin.grow.coupons.code') }}">{{ __('panel.coupon_make_code') }}</button></span></label>
            <fieldset class="wg-seg"><legend>{{ __('panel.offer_kind') }}</legend>
                @foreach (['percent' => 'percent', 'amount' => 'amount', 'free_delivery' => 'delivery'] as $type => $said)
                    @continue($mine && $type === 'free_delivery')
                    <label><input type="radio" name="kind" value="{{ $type }}" @checked($type === 'percent')><span>{{ __("panel.offer_kind_$said") }}</span></label>
                @endforeach
            </fieldset>
            <div class="wg-pair">
                <label class="wm-field" data-for="percent amount"><span data-for="percent">{{ __('panel.offer_value_percent') }}</span><span data-for="amount">{{ __('panel.offer_value_amount') }}</span><input name="discount" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.offer_min') }}</span><input name="min_purchase" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr" placeholder="0"></label>
            </div>
            <label class="wm-field" data-for="percent"><span>{{ __('admin.offer_most') }} <small>{{ __('panel.optional') }}</small></span><input name="max_discount" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
            <fieldset class="wg-seg gr-four" data-not-free><legend>{{ __('admin.offer_where') }}</legend>
                @foreach ($mine ? ['zones', 'stores'] : ['all', 'first', 'zones', 'stores'] as $where)<label><input type="radio" name="where" value="{{ $where }}" @checked($where === $spot)><span>{{ __($mine && $where === 'zones' ? 'admin.offer_where_mine' : "admin.offer_where_$where") }}</span></label>@endforeach
            </fieldset>
            <fieldset class="gr-ticks" data-when="where zones" data-not-free @if ($spot !== 'zones') hidden @endif><legend>{{ __('admin.offer_zones') }}</legend>@foreach ($zones as $zone)<label class="wg-check"><input type="checkbox" name="zones[]" value="{{ $zone->id }}" @checked($mine)>{{ $zone->display_name ?: $zone->name }}</label>@endforeach</fieldset>
            <div data-when="where stores" data-not-free hidden>@include('admin-views.grow._pick', ['what' => 'stores', 'name' => 'stores[]', 'label' => __('admin.offer_stores')])</div>
            <label class="wm-field" data-first="stores"><span>{{ __('admin.col_kind') }}</span><select name="module"><option value="">{{ __('admin.offer_every_store') }}</option>@foreach ($kinds as $kind)<option value="{{ $kind->id }}">{{ \App\Services\AdminPanel\StoreDesk::kind($kind->id) }}</option>@endforeach</select></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" value="{{ now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="expire_date" value="{{ now()->addDays(13)->toDateString() }}"></label>
            </div>
            <div class="wm-chips wg-quick">@foreach ([1, 7, 14, 30] as $days)<button type="button" data-length="{{ $days }}" data-end="expire_date">{{ __("panel.offer_days_$days") }}</button>@endforeach</div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.coupon_total') }}</span><input name="total_limit" inputmode="numeric" autocomplete="off" maxlength="8" dir="ltr" placeholder="{{ __('panel.coupon_no_limit') }}"></label>
                <label class="wm-field" data-first="first"><span>{{ __('panel.coupon_each') }}</span><input name="limit" inputmode="numeric" autocomplete="off" maxlength="6" dir="ltr" value="1" placeholder="{{ __('panel.coupon_no_limit') }}"></label>
            </div>
            <details class="wg-more"><summary>{{ __('admin.offer_people') }} <small>{{ __('panel.optional') }}</small></summary>
                @include('admin-views.grow._pick', ['what' => 'customers', 'name' => 'customers[]', 'label' => __('admin.offer_customers_pick'), 'about' => __('admin.offer_customers_about')])
            </details>
            <details class="wg-more"><summary>{{ __('admin.offer_names') }} <small>{{ __('panel.optional') }}</small></summary>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('panel.coupon_name_en') }}</span><input name="title_en" maxlength="191" dir="ltr" lang="en"></label>
                    <label class="wm-field"><span>{{ __('panel.coupon_name_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" lang="ar"></label>
                </div>
                <p class="wg-small">{{ __('panel.coupon_names_about') }}</p>
            </details>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.coupon_save') }}</button>
        </form>
    </dialog>
@endsection
