{{-- One rider (AD-6): their work, their money, what customers say, and what Waddy can change. --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\RiderDeskController;
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\RiderDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreFind;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::exact(...);
    $name = OrderBoard::name($rider);
    $mayOrder = AdminAccess::can('admin.orders.show');
    $is = $state;
    $state = fn ($status) => __('panel.state_' . (StoreFind::STATES[$status] ?? 'new'));
@endphp
@section('title', $name)
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="as-head">
            @include('admin-views.people._face', ['name' => $name, 'photo' => RiderDesk::photo($rider)])
            <div><h1 dir="auto">{{ $name }}</h1><p>@include('admin-views.people._rider_state', ['state' => $is]) <span><bdi dir="ltr">{{ $rider->phone }}</bdi> · {{ __('admin.rd_since', ['date' => $rider->created_at ? StoreDesk::day($rider->created_at) : '–']) }} · <bdi>#{{ $rider->id }}</bdi></span></p></div>
            <div class="as-do">
                <a class="wb-square ao-call" href="tel:{{ $rider->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>
                @if (AdminAccess::can('admin.message.with'))<a class="wp-go pe-write" href="{{ route('admin.message.with', ['rider', $rider->id]) }}">{{ $icon('chat') }}{{ __('admin.rd_write') }}</a>@endif
            </div>
        </div>
        <nav class="ao-seg as-tabs" aria-label="{{ $name }}">
            @foreach (RiderDeskController::TABS as $each)<a href="{{ route('admin.people.rider', [$rider->id, $each === 'overview' ? null : $each]) }}" @if ($each === $tab) aria-current="page" @endif>{{ __("admin.rd_tab_$each") }}</a>@endforeach
        </nav>
        @include($tab === 'orders' ? 'admin-views.people._orders' : "admin-views.people._rider_$tab")
    </div>
@endsection
