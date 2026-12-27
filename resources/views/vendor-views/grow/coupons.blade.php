{{-- Discount codes (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Models\Coupon;
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $cash = fn ($amount) => StoreOrderBoard::money(round($amount));
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet', 'full' => 'quiet'];
    $name = fn (Coupon $coupon, string $language) => (string) $coupon->translations->where('key', 'title')->firstWhere('locale', $language)?->value;
    $number = fn ($value) => $value ? rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') : '';
    $fill = fn (Coupon $coupon) => json_encode(['code' => $coupon->code, 'kind' => OfferWords::couponKind($coupon), 'discount' => $number($coupon->discount), 'max_discount' => $number($coupon->max_discount), 'min_purchase' => $number($coupon->min_purchase),
        'start_date' => substr((string) $coupon->start_date, 0, 10), 'expire_date' => substr((string) $coupon->expire_date, 0, 10), 'limit' => $coupon->limit ?: '', 'total_limit' => $coupon->total_limit ?: '',
        'title_en' => $name($coupon, 'en') ?: (string) $coupon->getRawOriginal('title'), 'title_ar' => $name($coupon, 'ar')]);
    $back = json_encode(['kind' => 'percent', 'discount' => 15, 'days' => 14, 'limit' => 1]);
@endphp

@section('title', __('panel.coupons'))

@include('vendor-views.grow._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.coupons') }}</h1>
        <button type="button" class="wp-go" data-open="wg-coupon" data-fill="{}" data-code>{{ $icon('plus') }}{{ __('panel.coupon_new') }}</button>
        <button type="button" hidden data-open="wg-coupon" data-fill="{{ $back }}" data-code @if (request('add') === 'back') data-press @endif></button>
    </div>
    <p class="wp-about">{{ __('panel.coupons_lead') }}</p>
    <div class="wm-dates">
        <nav class="wm-chips" aria-label="{{ __('panel.coupons') }}">
            <a href="{{ route('vendor.coupon.add-new') }}" @if (!$ended && $search === '') aria-current="true" @endif>{{ __('panel.coupon_now') }} <b>{{ $count['now'] }}</b></a>
            <a href="{{ route('vendor.coupon.add-new', ['show' => 'ended']) }}" @if ($ended && $search === '') aria-current="true" @endif>{{ __('panel.coupon_ended') }} <b>{{ $count['ended'] }}</b></a>
        </nav>
        <form class="wp-search wm-search" role="search">{{ $icon('search') }}<input type="search" name="search" value="{{ $search }}" placeholder="{{ __('panel.coupon_find') }}" aria-label="{{ __('panel.coupon_find') }}"></form>
    </div>

    @if ($coupons->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __($search === '' ? 'panel.coupon_none' : 'panel.coupon_none_found') }}</p></section>
    @else
        <section class="wh-card wm-list">
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.coupon_code') }}</th><th scope="col">{{ __('panel.coupon_gives') }}</th><th scope="col" class="wm-end">{{ __('panel.coupon_used') }}</th><th scope="col" class="wm-end">{{ __('panel.offer_sales') }}</th><th scope="col">{{ __('panel.coupon_state') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($coupons as $coupon)
                        @php($state = OfferWords::couponState($coupon))
                        @php($kind = OfferWords::couponKind($coupon))
                        @php($sold = $sales[mb_strtoupper((string) $coupon->code)] ?? null)
                        <tr>
                            <td><button type="button" class="wg-code" data-copy="{{ $coupon->code }}" data-said="{{ __('panel.coupon_copied', ['code' => $coupon->code]) }}" title="{{ __('panel.coupon_copy') }}"><bdi>{{ $coupon->code }}</bdi></button></td>
                            <td data-label="{{ __('panel.coupon_gives') }}"><span><b>{{ OfferWords::title($kind, $coupon->discount) }}</b><small>{{ OfferWords::conditions($kind, $coupon->min_purchase, $coupon->max_discount) }}</small></span></td>
                            <td class="wm-end" data-label="{{ __('panel.coupon_used') }}">{{ $coupon->total_limit ? __('panel.coupon_used_of', ['count' => (int) $coupon->total_uses, 'total' => $coupon->total_limit]) : (int) $coupon->total_uses }}</td>
                            <td class="wm-end" data-label="{{ __('panel.offer_sales') }}">{{ $sold ? $cash($sold->sales) : '–' }}</td>
                            <td data-label="{{ __('panel.coupon_state') }}"><span><span class="wm-state" data-state="{{ $tone[$state] ?? '' }}">{{ __("panel.offer_state_$state") }}</span><small>{{ __('panel.coupon_until', ['date' => OfferWords::day((string) $coupon->expire_date)]) }}</small></span></td>
                            <td><div class="wg-acts">
                                @if (in_array($state, ['live', 'soon', 'paused'], true))@include('vendor-views.grow._switch', ['url' => route('vendor.coupon.status', $coupon->id), 'on' => (bool) $coupon->status, 'label' => __('panel.coupon_switch', ['code' => $coupon->code])])@endif
                                <button type="button" class="wp-link" data-open="wg-coupon" data-fill="{{ $fill($coupon) }}" data-action="{{ route('vendor.coupon.update', $coupon->id) }}" data-title="{{ __('panel.coupon_edit', ['code' => $coupon->code]) }}">{{ __('panel.edit') }}</button>
                                <form action="{{ route('vendor.coupon.delete', $coupon->id) }}" data-send data-ask="{{ __('panel.coupon_delete_ask', ['code' => $coupon->code]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @include('vendor-views.money._pages', ['list' => $coupons])
        </section>
    @endif

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-coupon" aria-labelledby="wg-coupon-title">
        <form action="{{ route('vendor.coupon.store') }}" data-send novalidate>
            @csrf
            <header><h2 id="wg-coupon-title">{{ __('panel.coupon_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <label class="wm-field"><span>{{ __('panel.coupon_code') }}</span><span class="wg-code-field"><input name="code" maxlength="100" autocomplete="off" autocapitalize="characters" spellcheck="false" dir="ltr"><button type="button" class="wp-plain" data-make="{{ route('vendor.coupon.code') }}">{{ __('panel.coupon_make_code') }}</button></span></label>
            <fieldset class="wg-seg">
                <legend>{{ __('panel.offer_kind') }}</legend>
                @foreach (['percent' => 'percent', 'amount' => 'amount', 'free_delivery' => 'delivery'] as $type => $word)
                    <label><input type="radio" name="kind" value="{{ $type }}" @checked($type === 'percent')><span>{{ __("panel.offer_kind_$word") }}</span></label>
                @endforeach
            </fieldset>
            <div class="wg-pair">
                <label class="wm-field" data-for="percent amount"><span data-for="percent">{{ __('panel.offer_value_percent') }}</span><span data-for="amount">{{ __('panel.offer_value_amount') }}</span><input name="discount" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.offer_min') }}</span><input name="min_purchase" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr" placeholder="0"></label>
            </div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" value="{{ now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="expire_date" value="{{ now()->addDays(13)->toDateString() }}"></label>
            </div>
            <div class="wm-chips wg-quick">@foreach ([1, 7, 14, 30] as $days)<button type="button" data-length="{{ $days }}" data-end="expire_date">{{ __("panel.offer_days_$days") }}</button>@endforeach</div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.coupon_each') }}</span><input name="limit" inputmode="numeric" autocomplete="off" maxlength="6" dir="ltr" value="1" placeholder="{{ __('panel.coupon_no_limit') }}"></label>
                <label class="wm-field"><span>{{ __('panel.coupon_total') }}</span><input name="total_limit" inputmode="numeric" autocomplete="off" maxlength="8" dir="ltr" placeholder="{{ __('panel.coupon_no_limit') }}"></label>
            </div>
            <details class="wg-more"><summary>{{ __('panel.offer_more') }} <small>{{ __('panel.optional') }}</small></summary>
                <label class="wm-field" data-for="percent"><span>{{ __('panel.offer_max') }}</span><input name="max_discount" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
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
