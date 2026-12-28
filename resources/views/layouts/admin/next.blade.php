{{-- The light layout of redesigned admin pages: no Bootstrap, no jQuery. --}}
<!DOCTYPE html>
<html dir="{{ session('site_direction', 'ltr') ?: 'ltr' }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · Waddy</title>
    <link rel="icon" type="image/png" href="{{ asset('public/assets/admin/frame/logo-en.png') }}">
    @stack('head')
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('shell.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('motion.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/frame/frame.css') }}?v={{ @filemtime(public_path('assets/admin/frame/frame.css')) }}">
</head>
<body class="wd">
@include('layouts.admin.partials._shell')
<main class="wd-main">
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
