{{-- The pages before the dashboard: signing in and a new password (RD-9). Needs $direction, $languages, $support. --}}
@php
    $design = \App\Support\VendorDesign::class;
    $config = ['step' => session('sign_step'), 'words' => ['failed' => __('panel.failed')]];
    foreach (['show' => 'sign_show', 'hide' => 'sign_hide', 'again' => 'sign_code_again', 'againIn' => 'sign_code_again_in'] as $name => $word) {
        $config['words'][$name] = __("panel.$word");
    }
@endphp
<!DOCTYPE html>
<html dir="{{ $direction }}" lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#1EF2A0">
    <title>@yield('title') · Waddy Partner</title>
    <link rel="icon" href="{{ $design::asset('mark.png') }}">
    <link rel="stylesheet" href="{{ $design::asset('shell.css') }}">
    <link rel="stylesheet" href="{{ $design::asset('sign-in.css') }}">
</head>
<body class="wd si">
<div class="si-side">
    <img class="si-w" src="{{ $design::asset('w.png') }}" alt="" width="240" height="167">
    <p class="si-hello">{{ __('panel.sign_hello') }}</p>
    {{-- What waits inside, as a picture. --}}
    <div class="si-show" aria-hidden="true">
        <div>{{ $design::icon('bag') }}<b>{{ __('panel.new_order_one') }}</b><i>{{ __('panel.new_order_open') }}</i></div>
        <div>{{ $design::icon('rider') }}<b>{{ __('panel.sign_show_rider') }}</b></div>
        <div>{{ $design::icon('money') }}<b>{{ __('panel.news_payout') }}</b></div>
    </div>
</div>
<main class="si-main">
    <header>
        <img src="{{ $design::asset(app()->getLocale() === 'ar' ? 'logo-ar.png' : 'logo-en.png') }}" alt="Waddy" width="60" height="60">
        <nav aria-label="{{ __('panel.sign_language') }}">
            @foreach ($languages as $code)
                <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}">{{ ['ar' => 'العربية', 'en' => 'English'][$code] ?? strtoupper($code) }}</a>
            @endforeach
        </nav>
    </header>
    <div class="si-card">
        <p class="si-said" id="si-said" role="status" @if (!session('panel_said')) hidden @endif>{{ session('panel_said') }}</p>
        @yield('content')
    </div>
    @if ($support)
        <footer>{{ __('panel.sign_help') }} <a href="tel:{{ preg_replace('/[^\d+]/', '', $support) }}" dir="ltr">{{ $support }}</a></footer>
    @endif
</main>
<script type="application/json" id="si-config">@json($config)</script>
<script src="{{ $design::asset('sign-in.js') }}" defer></script>
</body>
</html>
