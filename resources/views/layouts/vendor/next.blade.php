{{-- The light layout of redesigned dashboard pages: no Bootstrap, no jQuery, under 300 KB in all (docs: vendor_dashboard_redesign_plan.md). --}}
@php
    $store = \App\CentralLogics\Helpers::get_store_data();
    $dir = session('vendor_site_direction', 'ltr');
@endphp
<!DOCTYPE html>
<html dir="{{ $dir }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title')</title>
    <link rel="icon" href="{{ \App\Support\VendorDesign::asset('mark.png') }}">
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('shell.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('motion.css') }}">
    @stack('head')
</head>
<body class="wd">
@include('layouts.vendor.partials._shell')
<main class="wd-main">
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
