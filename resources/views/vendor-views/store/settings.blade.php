{{-- Orders and delivery (RD-6): switches save at once, every number is a small form of its own. --}}
@extends('layouts.vendor.next')

@section('title', __('panel.settings'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.settings') }}</h1></div>

    @include('vendor-views.store._setup')

    @if ($holidays !== null)
        @include('vendor-views.store._holidays')
    @endif
@endsection
