{{-- The admin's Home (AD-3). home.js asks for _home again while the page is open; orders.js does what the buttons say. --}}
@extends('layouts.admin.next')
@php $config = ['panel' => route('admin.orders.panel', 'ID'), 'text' => ['undo' => __('admin.undo')]]; @endphp
@section('title', __('admin.home'))
@include('admin-views.orders._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/home/home.css') }}?v={{ @filemtime(public_path('assets/admin/home/home.css')) }}">@endpush
@section('content')
    @include('admin-views.home._home')
    <dialog class="wb-side" id="ao-side" aria-label="{{ __('panel.order') }}"></dialog>
@endsection
@push('scripts')
    <script type="application/json" id="ao-config">@json($config)</script>
    <script src="{{ asset('public/assets/admin/home/home.js') }}?v={{ @filemtime(public_path('assets/admin/home/home.js')) }}" defer></script>
@endpush
