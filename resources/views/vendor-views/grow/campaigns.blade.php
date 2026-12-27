{{-- Waddy's campaigns: join one, and the store's products in them (RD-5). --}}
@extends('layouts.vendor.next')

@php
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    use App\Support\VendorDesign;
    $tone = ['confirmed' => 'paid', 'rejected' => 'refused'];
    $when = fn ($one) => $one->start_date && $one->end_date ? OfferWords::when($one->start_date->toDateString(), $one->end_date->toDateString(), $one->start_time ? \Illuminate\Support\Carbon::parse($one->start_time)->format('H:i') : null, $one->end_time ? \Illuminate\Support\Carbon::parse($one->end_time)->format('H:i') : null) : __('panel.campaign_always');
@endphp

@section('title', __('panel.campaigns'))

@include('vendor-views.grow._files')

@section('content')
    <h1 class="wm-title">{{ __('panel.campaigns') }}</h1>
    <p class="wp-about">{{ __('panel.campaigns_lead') }}</p>

    @if ($campaigns->isEmpty())
        <section class="wh-card wh-calm"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72"><p>{{ __('panel.campaign_none') }}</p></section>
    @endif
    <ul class="wg-cards">
        @foreach ($campaigns as $campaign)
            @php($state = $campaign->stores->first()?->pivot->campaign_status)
            <li class="wh-card">
                <img class="wg-picture" src="{{ $campaign->image_full_url }}" alt="" loading="lazy" style="aspect-ratio: 2">
                <div class="wg-top"><div><h2>{{ $campaign->title }}</h2><p>{{ $when($campaign) }}</p></div>@if ($state)<span class="wm-state" data-state="{{ $tone[$state] ?? '' }}">{{ __("panel.campaign_state_$state") }}</span>@endif</div>
                @if ($campaign->description)<p class="wg-small">{{ \Illuminate\Support\Str::limit(strip_tags($campaign->description), 180) }}</p>@endif
                <div class="wm-row">
                    @if (!$state)<form action="{{ route('vendor.campaign.join', $campaign->id) }}" data-send>@csrf<button class="wp-go">{{ __('panel.campaign_join') }}</button></form>
                    @elseif ($state !== 'rejected')<form action="{{ route('vendor.campaign.leave', $campaign->id) }}" data-send data-ask="{{ __('panel.campaign_leave_ask') }}">@csrf<button class="wp-link wp-bad">{{ __('panel.campaign_leave') }}</button></form>@endif
                </div>
            </li>
        @endforeach
    </ul>
    @include('vendor-views.money._pages', ['list' => $campaigns])

    @if ($items->isNotEmpty())
        <section class="wh-card wm-list wg-past">
            <h2>{{ __('panel.campaign_items') }}</h2>
            <table class="wm-table">
                <thead><tr><th scope="col">{{ __('panel.col_product') }}</th><th scope="col">{{ __('panel.campaign_when') }}</th><th scope="col" class="wm-end">{{ __('panel.campaign_price') }}</th></tr></thead>
                <tbody>@foreach ($items as $item)<tr><td><b>{{ $item->title }}</b></td><td data-label="{{ __('panel.campaign_when') }}">{{ $when($item) }}</td><td class="wm-end" data-label="{{ __('panel.campaign_price') }}">{{ StoreOrderBoard::money($item->price) }}</td></tr>@endforeach</tbody>
            </table>
        </section>
    @endif
@endsection
