@php($waddy = request()->is('vendor-panel*', 'admin', 'admin/*'))
@if ($waddy)
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('title')</title>
        @include('layouts.vendor.partials._look')
    </head>
    <body class="wd wd-auth">
        <main class="d-flex flex-column align-items-center justify-content-center text-center px-3" style="min-height: 100vh">
            <img src="{{ asset('public/assets/admin/svg/illustrations/think.svg') }}" alt="">
            <h1 class="display-1 mb-0 mt-3">@yield('code')</h1>
            <p class="lead">@hasSection('waddy') @yield('waddy') @else @yield('message') @endif</p>
            <a class="btn btn-primary" href="{{ url(request()->is('vendor-panel*') ? 'vendor-panel' : 'admin') }}">{{ __('admin.home') }}</a>
        </main>
    </body>
</html>
@else
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>@yield('title')</title>

        <!-- Fonts -->
        <link rel="dns-prefetch" href="//fonts.gstatic.com">
        <link href="https://fonts.googleapis.com/css?family=Nunito" rel="stylesheet">

        <!-- Styles -->
        <style>
            html, body {
                background-color: #fff;
                color: #636b6f;
                font-family: 'Nunito', sans-serif;
                font-weight: 100;
                height: 100vh;
                margin: 0;
            }

            .full-height {
                height: 100vh;
            }

            .flex-center {
                align-items: center;
                display: flex;
                justify-content: center;
            }

            .position-ref {
                position: relative;
            }

            .code {
                border-inline-end: 2px solid;
                font-size: 26px;
                padding: 0 15px 0 15px;
                text-align: center;
            }

            .message {
                font-size: 18px;
                text-align: center;
            }
        </style>
    </head>
    <body>
        <div class="flex-center position-ref full-height">
            <div class="code">
                @yield('code')
            </div>

            <div class="message" style="padding: 10px;">
                @yield('message')
            </div>
        </div>
    </body>
</html>
@endif
