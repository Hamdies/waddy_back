{{-- What went into and out of all customers' wallets, or their points (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $money = $which === 'money';
    $sum = fn ($value) => $money ? StoreOrderBoard::money($value) : number_format((float) $value);
    $mayOrder = AdminAccess::can('admin.orders.show');
    $keep = array_filter(['type' => $with['type'], 'q' => $with['typed']]);
    $title = __($money ? 'admin.page_wallet_report' : 'admin.page_points_report');
@endphp
@section('title', $title)
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ $title }}</h1></div>
        @include('vendor-views.money._dates', ['sheet' => route('admin.people.wallets', ['which' => $which, 'as' => 'xlsx'] + $range->query() + $keep)])
        <div class="wm-tiles pe-three">
            <section class="wh-card wh-today"><h2>{{ __($money ? 'admin.held_money' : 'admin.held_points') }}</h2><strong>{{ $sum($held['sum']) }}</strong><small>{{ trans_choice('admin.held_with', $held['many'], ['count' => number_format($held['many'])]) }}</small></section>
            <section class="wh-card"><h2>{{ __('admin.move_in') }}</h2><strong>{{ $sum($sums['in']) }}</strong><small>{{ __('admin.move_in_about') }}</small></section>
            <section class="wh-card"><h2>{{ __('admin.move_out') }}</h2><strong>{{ $sum($sums['out']) }}</strong><small>{{ __($money ? 'admin.move_out_about' : 'admin.move_out_points') }}</small></section>
        </div>
        <div class="mo-filter">
            <form data-filter role="search">
                @foreach ($range->query() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.cust_find') }}" aria-label="{{ __('admin.cust_find') }}"></label>
                @if (count($types) > 1)<select name="type" aria-label="{{ __('admin.move_what') }}"><option value="">{{ __('admin.move_every') }}</option>@foreach ($types as $type => $word)<option value="{{ $type }}" @selected($with['type'] === $type)>{{ $word }}</option>@endforeach</select>@endif
            </form>
        </div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($keep ? 'panel.search_empty' : 'admin.move_none') }}</p>
        @else
            <section class="wh-card wm-list">@include('admin-views.people._moves', ['list' => $rows, 'of' => $which, 'who' => true])</section>
        @endif
    </div>
@endsection
