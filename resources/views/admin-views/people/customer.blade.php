{{-- One customer (AD-6): what they ordered, their money, and what Waddy can change. --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\CustomerDeskController;
    use App\Services\AdminPanel\CustomerDesk;
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreFind;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::exact(...);
    $name = OrderBoard::name($user);
    $mayOrder = AdminAccess::can('admin.orders.show');
    $state = fn ($status) => __('panel.state_' . (StoreFind::STATES[$status] ?? 'new'));
@endphp
@section('title', $name)
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="as-head">
            @include('admin-views.people._face', ['name' => $name, 'photo' => CustomerDesk::photo($user)])
            <div><h1 dir="auto">{{ $name }}</h1><p>@unless ($user->status)<span class="wb-time" data-tone="late">{{ __('admin.cust_off') }}</span>@endunless <span>@if ($user->phone)<bdi dir="ltr">{{ $user->phone }}</bdi> · @endif{{ __('admin.cust_since', ['date' => $user->created_at ? StoreDesk::day($user->created_at) : '–']) }} · <bdi>#{{ $user->id }}</bdi></span></p></div>
            <div class="as-do">
                @if ($user->phone)<a class="wb-square ao-call" href="tel:{{ $user->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                @if (AdminAccess::can('admin.message.with'))<a class="wp-go pe-write" href="{{ route('admin.message.with', ['customer', $user->id]) }}">{{ $icon('chat') }}{{ __('admin.cust_write') }}</a>@endif
            </div>
        </div>
        <nav class="ao-seg as-tabs" aria-label="{{ $name }}">
            @foreach (CustomerDeskController::TABS as $each)<a href="{{ route('admin.people.customer', [$user->id, $each === 'overview' ? null : $each]) }}" @if ($each === $tab) aria-current="page" @endif>{{ __("admin.cust_tab_$each") }}</a>@endforeach
        </nav>
        @include("admin-views.people._$tab")
    </div>
@endsection
