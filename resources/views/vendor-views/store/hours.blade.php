{{-- Opening hours as a week, and days off (RD-6). --}}
@extends('layouts.vendor.next')

@section('title', __('panel.hours'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.hours') }}</h1></div>
    @include('vendor-views.store._week')
@endsection
