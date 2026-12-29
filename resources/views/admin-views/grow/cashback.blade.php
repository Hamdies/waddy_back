{{-- Money back to the wallet after an order (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\OfferDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\StoreWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::money(...);
    $plain = OfferDesk::plain(...);
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet', 'soon' => ''];
    $mine = app()->getLocale() === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
@endphp
@section('title', __('admin.page_cashback'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_cashback') }}</h1><p class="al-about">{{ __('admin.cash_about') }}</p></div>
            @if ($may)<button type="button" class="wp-go as-new" data-open="gr-cash" data-fill="{}" @if ($add) data-press @endif>{{ $icon('plus') }}{{ __('admin.cash_new') }}</button>@endif
        </div>
        @unless ($on)<div class="ao-tip pe-gap" data-tone="warm">{{ $icon('warn') }}<p><b>{{ __('admin.cash_closed') }}</b><span>{{ __('admin.cash_closed_about') }}</span></p></div>@endunless
        @if ($offers->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.cash_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.bonus_name') }}</th><th scope="col">{{ __('admin.bonus_gives') }}</th><th scope="col">{{ __('admin.offer_for') }}</th><th scope="col" class="wm-end">{{ __('admin.cash_given') }}</th><th scope="col">{{ __('admin.col_state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($offers as $offer)
                    @php
                        $titles = StoreWords::written($offer, 'title');
                        $called = ($titles[$mine[0]] ?? '') ?: (($titles[$mine[1]] ?? '') ?: $offer->getRawOriginal('title'));
                        $state = OfferDesk::cashbackState($offer);
                        $percent = $offer->cashback_type === 'percentage';
                        $customers = OfferDesk::customers($offer);
                        $fill = ['title_en' => $titles['en'] ?? '', 'title_ar' => $titles['ar'] ?? '', 'kind' => $offer->cashback_type, 'value' => $plain($offer->cashback_amount), 'most' => $percent ? $plain($offer->max_discount) : '', 'least' => $plain($offer->min_purchase), 'each' => $offer->same_user_limit,
                            'start_date' => substr((string) $offer->start_date, 0, 10), 'expire_date' => substr((string) $offer->end_date, 0, 10)];
                        $picks = ['customers' => array_map(fn ($id) => ['id' => $id, 'text' => $names['customers'][$id] ?? "#$id"], $customers)];
                    @endphp
                    <tr><td><b dir="auto">{{ $called }}</b></td>
                        <td data-label="{{ __('admin.bonus_gives') }}"><span><b>{{ __('admin.cash_back', ['what' => $percent ? $plain($offer->cashback_amount) . '%' : $cash($offer->cashback_amount)]) }}</b><small>{{ $offer->min_purchase > 0 ? __('panel.off_from', ['amount' => $cash($offer->min_purchase)]) : __('panel.off_any') }}@if ($percent) · {{ __('admin.bonus_top', ['amount' => $cash($offer->max_discount)]) }}@endif</small></span></td>
                        <td class="gr-for" data-label="{{ __('admin.offer_for') }}"><span>{{ OfferDesk::whom($customers, $names['customers']) ?? __('admin.offer_everybody') }}<small>{{ trans_choice('admin.offer_each', $offer->same_user_limit, ['count' => $offer->same_user_limit]) }}</small></span></td>
                        <td class="wm-end" data-label="{{ __('admin.cash_given') }}"><span>{{ $cash(round($given[$offer->id] ?? 0)) }}<small>{{ trans_choice('admin.cash_times', $offer->total_used, ['count' => number_format($offer->total_used)]) }}</small></span></td>
                        <td data-label="{{ __('admin.col_state') }}"><span><span class="wm-state" data-state="{{ $tone[$state] }}">{{ __("panel.offer_state_$state") }}</span><small>{{ OfferDesk::days($offer->start_date, $offer->end_date) }}</small></span></td>
                        <td>@if ($may)<div class="wg-acts">
                            @if ($state !== 'over')@include('vendor-views.grow._switch', ['url' => route('admin.grow.cashback.turn', $offer->id), 'on' => (bool) $offer->status, 'label' => __('panel.item_on_of', ['name' => $called])])@endif
                            <button type="button" class="wp-link" data-open="gr-cash" data-fill="{{ json_encode($fill) }}" data-picks="{{ json_encode($picks) }}" data-action="{{ route('admin.grow.cashback.save', $offer->id) }}" data-title="{{ __('admin.word_edit', ['name' => $called]) }}">{{ __('panel.edit') }}</button>
                            <form action="{{ route('admin.grow.cashback.drop', $offer->id) }}" data-send data-ask="{{ __('admin.word_delete_ask', ['name' => $called]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                        </div>@endif</td></tr>
                @endforeach</tbody></table>
                @include('vendor-views.money._pages', ['list' => $offers])
            </section>
        @endif
    </div>
    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-cash" aria-labelledby="gr-cash-title">
        <form action="{{ route('admin.grow.cashback.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-cash-title">{{ __('admin.cash_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="191" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" autocomplete="off"></label>
            </div>
            <fieldset class="wg-seg"><legend>{{ __('admin.cash_kind') }}</legend>
                @foreach (['percentage', 'amount'] as $kind)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($kind === 'percentage')><span>{{ __("admin.cash_kind_$kind") }}</span></label>@endforeach
            </fieldset>
            <div class="wg-pair">
                <label class="wm-field"><span data-for="percentage">{{ __('admin.cash_percent') }}</span><span data-for="amount">{{ __('admin.cash_amount') }}</span><input name="value" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.offer_min') }}</span><input name="least" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off" placeholder="0"></label>
            </div>
            <label class="wm-field" data-for="percentage"><span>{{ __('admin.bonus_most') }}</span><input name="most" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" value="{{ now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="expire_date" value="{{ now()->addDays(29)->toDateString() }}"></label>
            </div>
            <label class="wm-field"><span>{{ __('panel.coupon_each') }}</span><input name="each" inputmode="numeric" maxlength="6" dir="ltr" autocomplete="off" value="1"></label>
            <details class="wg-more"><summary>{{ __('admin.offer_people') }} <small>{{ __('panel.optional') }}</small></summary>
                @include('admin-views.grow._pick', ['what' => 'customers', 'name' => 'customers[]', 'label' => __('admin.offer_customers_pick'), 'about' => __('admin.cash_customers_about')])
            </details>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    @endif
@endsection
