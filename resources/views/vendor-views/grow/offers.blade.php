{{-- Offers the store pays for, and ideas for new ones (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $cash = fn ($amount) => StoreOrderBoard::money(round($amount));
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet'];
    // What the form is filled with to run an offer once more, from today.
    $again = fn ($offer) => json_encode(['type' => $offer->type, 'value' => $offer->value ?: '', 'min_order' => $offer->min_order ?: '', 'max_discount' => $offer->max_discount ?: '', 'budget' => $offer->budget ?: '',
        'days' => min(30, (int) \Illuminate\Support\Carbon::parse($offer->start_date)->diffInDays($offer->end_date) + 1)]
        + (str_starts_with($offer->start_time, '00:00') && str_starts_with($offer->end_time, '23:59') ? [] : ['start_time' => substr($offer->start_time, 0, 5), 'end_time' => substr($offer->end_time, 0, 5)]));
@endphp

@section('title', __('panel.offers'))

@include('vendor-views.grow._files')

@section('content')
    <div class="wp-head">
        <h1>{{ __('panel.offers') }}</h1>
        <button type="button" class="wp-go" data-open="wg-offer" data-fill="{}">{{ $icon('plus') }}{{ __('panel.offer_new') }}</button>
    </div>
    <p class="wp-about">{{ __('panel.offers_lead') }}</p>

    @if ($current->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.offer_none') }}</p></section>
    @else
        <ul class="wg-cards wg-wide">
            @foreach ($current as ['offer' => $offer, 'state' => $state, 'results' => $results])
                <li class="wh-card">
                    <div class="wg-top"><div><h2>{{ OfferWords::title($offer->type, $offer->value) }}</h2>
                        <p>{{ OfferWords::conditions($offer->type, $offer->min_order, $offer->max_discount) }}</p><p>{{ OfferWords::when($offer->start_date, $offer->end_date, $offer->start_time, $offer->end_time) }}</p></div>
                        <span class="wm-state" data-state="{{ $tone[$state] ?? '' }}">{{ __("panel.offer_state_$state") }}</span></div>
                    <dl class="wg-numbers">
                        <div><dd>{{ $results['orders'] }}</dd><dt>{{ __('panel.offer_orders') }}</dt></div>
                        <div><dd>{{ $cash($results['sales']) }}</dd><dt>{{ __('panel.offer_sales') }}</dt></div>
                        <div><dd>{{ $results['new_customers'] }}</dd><dt>{{ __('panel.offer_new_people') }}</dt></div>
                        <div><dd>{{ $cash($results['cost']) }}</dd><dt>{{ __('panel.offer_cost') }}</dt></div>
                    </dl>
                    @if ($results['orders'] && $results['avg_order_before'])<p class="wg-small">{{ __('panel.offer_usual', ['now' => $cash($results['avg_order']), 'before' => $cash($results['avg_order_before'])]) }}</p>@endif
                    @if ($offer->budget)
                        <div class="wg-bar" aria-hidden="true"><i style="inline-size:{{ round(100 * max(0, min(1, ($offer->budget - $results['budget_left']) / $offer->budget))) }}%"></i></div>
                        <p class="wg-small">{{ __('panel.offer_budget_left', ['left' => $cash($results['budget_left']), 'budget' => $cash($offer->budget)]) }}</p>
                    @endif
                    <div class="wm-row">
                        <form action="{{ route('vendor.offer.status', $offer->id) }}" data-send>@csrf<input type="hidden" name="status" value="{{ $state === 'paused' ? 'active' : 'paused' }}"><button class="wp-plain">{{ __($state === 'paused' ? 'panel.offer_resume' : 'panel.offer_pause') }}</button></form>
                        <form action="{{ route('vendor.offer.status', $offer->id) }}" data-send data-ask="{{ __('panel.offer_end_ask') }}">@csrf<input type="hidden" name="status" value="ended"><button class="wp-link wp-bad">{{ __('panel.offer_end') }}</button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($ideas)
        <section class="wg-ideas" aria-labelledby="wg-ideas">
            <h2 id="wg-ideas">{{ __('panel.ideas') }}</h2>
            <ul class="wh-card wh-needs">
                @foreach ($ideas as $idea)
                    <li><span class="wh-round" aria-hidden="true">{{ $icon($idea['icon']) }}</span><p><b>{{ $idea['title'] }}</b><span>{{ $idea['about'] }}</span></p>
                        @if (isset($idea['url']))<a class="wh-do" href="{{ $idea['url'] }}">{{ $idea['button'] }}</a>
                        @else<button type="button" class="wh-do" data-open="wg-offer" @if (request('add') === $idea['icon']) data-press @endif data-fill="{{ json_encode($idea['fill']) }}">{{ $idea['button'] }}</button>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($past->isNotEmpty())
        <section class="wh-card wm-list wg-past">
            <h2>{{ __('panel.offer_past') }}</h2>
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.offers') }}</th><th scope="col">{{ __('panel.campaign_when') }}</th><th scope="col" class="wm-end">{{ __('panel.offer_orders') }}</th><th scope="col" class="wm-end">{{ __('panel.offer_sales') }}</th><th scope="col" class="wm-end">{{ __('panel.offer_cost') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($past as ['offer' => $offer, 'results' => $results])
                        <tr>
                            <td><b>{{ OfferWords::title($offer->type, $offer->value) }}</b><small>{{ OfferWords::conditions($offer->type, $offer->min_order, $offer->max_discount) }}</small></td>
                            <td data-label="{{ __('panel.campaign_when') }}">{{ OfferWords::when($offer->start_date, $offer->end_date, $offer->start_time, $offer->end_time) }}@if (in_array($offer->ended_reason, ['budget', 'replaced'], true))<small>{{ __("panel.offer_over_$offer->ended_reason") }}</small>@endif</td>
                            <td class="wm-end" data-label="{{ __('panel.offer_orders') }}">{{ $results['orders'] }}</td>
                            <td class="wm-end" data-label="{{ __('panel.offer_sales') }}">{{ $cash($results['sales']) }}</td>
                            <td class="wm-end" data-label="{{ __('panel.offer_cost') }}">{{ $cash($results['cost']) }}</td>
                            <td class="wm-end"><button type="button" class="wp-link" data-open="wg-offer" data-fill="{{ $again($offer) }}">{{ __('panel.offer_again') }}</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    <dialog class="wd-dialog wp-dialog wg-dialog" id="wg-offer" aria-labelledby="wg-offer-title">
        <form action="{{ route('vendor.offer.store') }}" data-send data-preview="{{ route('vendor.offer.preview') }}" novalidate>
            @csrf
            <header><h2 id="wg-offer-title">{{ __('panel.offer_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg">
                <legend>{{ __('panel.offer_kind') }}</legend>
                @foreach (['percent' => 'percent', 'amount' => 'amount', 'free_delivery' => 'delivery'] as $type => $word)
                    <label><input type="radio" name="type" value="{{ $type }}" @checked($type === ($waddyDiscount ? 'amount' : 'percent')) @disabled($type === 'percent' && $waddyDiscount)><span>{{ __("panel.offer_kind_$word") }}</span></label>
                @endforeach
            </fieldset>
            @if ($waddyDiscount)<p class="wg-small">{{ __('panel.offer_waddy_running') }}</p>@endif
            <div class="wg-pair">
                <label class="wm-field" data-for="percent amount"><span data-for="percent">{{ __('panel.offer_value_percent') }}</span><span data-for="amount">{{ __('panel.offer_value_amount') }}</span><input name="value" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.offer_min') }}</span><input name="min_order" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr" placeholder="0"></label>
            </div>
            <div class="wm-chips wg-quick" data-for="percent">@foreach ([10, 15, 20, 25] as $value)<button type="button" data-set="value" data-value="{{ $value }}"><bdi>{{ $value }}%</bdi></button>@endforeach</div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" min="{{ $today->toDateString() }}" value="{{ $today->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="end_date" min="{{ $today->toDateString() }}" value="{{ $today->copy()->addDays(6)->toDateString() }}"></label>
            </div>
            <div class="wm-chips wg-quick">@foreach ([1, 7, 14, 30] as $days)<button type="button" data-length="{{ $days }}" data-end="end_date">{{ __("panel.offer_days_$days") }}</button>@endforeach</div>
            <label class="wg-check"><input type="checkbox" name="hours" value="1" data-shows="wg-hours"><span>{{ __('panel.offer_hours') }}</span></label>
            <div class="wg-pair" id="wg-hours" hidden>
                <label class="wm-field"><span>{{ __('panel.offer_hours_from') }}</span><input type="time" name="start_time" value="15:00"></label>
                <label class="wm-field"><span>{{ __('panel.offer_hours_to') }}</span><input type="time" name="end_time" value="18:00"></label>
            </div>
            <details class="wg-more"><summary>{{ __('panel.offer_more') }} <small>{{ __('panel.optional') }}</small></summary>
                <div class="wg-pair">
                    <label class="wm-field" data-for="percent"><span>{{ __('panel.offer_max') }}</span><input name="max_discount" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                    <label class="wm-field"><span>{{ __('panel.offer_budget') }}</span><input name="budget" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"><small>{{ __('panel.offer_budget_about') }}</small></label>
                </div>
            </details>
            <div class="wg-seen" data-seen hidden aria-live="polite">
                <small>{{ __('panel.offer_seen') }}</small><b data-say="title"></b><span data-say="about"></span><span data-say="when"></span>
                <p data-say="cost"></p><p data-say="replaces" class="wg-warn"></p>
                <p data-for="percent amount">{{ __('panel.offer_pays', ['percent' => rtrim(rtrim(number_format($commission, 2), '0'), '.')]) }}</p><p data-for="free_delivery">{{ __('panel.offer_pays_delivery') }}</p>
            </div>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.offer_start') }}</button>
        </form>
    </dialog>
@endsection
