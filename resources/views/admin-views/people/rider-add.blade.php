{{-- A new rider of Waddy (AD-6): can sign in at once. --}}
@extends('layouts.admin.next')
@section('title', __('admin.page_rider_add'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe as-narrow">
        <div class="ao-head"><h1>{{ __('admin.page_rider_add') }}</h1></div>
        @if ($vehicles->isEmpty())<div class="ao-tip pe-gap" data-tone="warm">{{ \App\Support\VendorDesign::icon('warn') }}<p><b>{{ __('admin.rd_no_vehicle') }}</b><span><a class="wm-a" href="{{ route('admin.people.riders.vehicles') }}">{{ __('admin.page_vehicles') }}</a></span></p></div>@endif
        <form class="wh-card ws-card" action="{{ route('admin.people.riders.add') }}" data-send novalidate>
            @csrf
            @include('admin-views.people._rider_form', ['rider' => null])
            @include('admin-views.people._rider_password', ['needed' => true])
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('admin.rd_add_do') }}</button>
        </form>
    </div>
@endsection
