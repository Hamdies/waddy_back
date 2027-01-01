{{-- The admin's menu and top bar, around every page. The look and most of the script are the store dashboard's (public/assets/vendor). --}}
@php
    use App\Support\AdminAccess;
    use App\Support\AdminMenu;
    use App\Support\VendorDesign;

    $wdMenu = AdminMenu::entries();
    $wdHere = collect($wdMenu)->firstWhere('active', true);
    $wdTab = collect($wdHere['tabs'] ?? [])->firstWhere('active', true);
    $wdPages = array_filter($wdTab['pages'] ?? [], fn ($page) => !$page['hidden'] || $page['active']);
    $wdKinds = AdminMenu::choices();
    $wdUser = auth('admin')->user();
    $wdArabic = app()->getLocale() === 'ar';
    $wdLanguages = collect(json_decode(\App\Models\BusinessSetting::where('key', 'system_language')->value('value') ?? '[]', true))
        ->where('status', 1)->where('code', '!=', app()->getLocale())
        ->map(fn ($l) => ['code' => $l['code'], 'name' => ['ar' => 'عربي', 'en' => 'English'][$l['code']] ?? strtoupper($l['code'])])->values();
    $wdIcon = VendorDesign::icon(...);
    // Found in either language, whatever the page is shown in.
    $wdWords = fn ($key) => __("admin.$key", [], 'en') . ' ' . __("admin.$key", [], 'ar');
    $wdMore = AdminMenu::WORDS;
    // On a phone the bar holds four entries, and the rest are under More.
    $wdMain = array_slice(array_values(array_filter(['home', 'orders', 'stores', 'money', 'products', 'people', 'grow', 'settings'], fn ($key) => isset($wdMenu[$key]))), 0, count($wdMenu) > 5 ? 4 : 5);
    $wdMay = fn ($route) => AdminAccess::can($route);
    $wdOrders = $wdMay('admin.orders.board');
    $wdConfig = [
        'csrf' => csrf_token(),
        'said' => session('panel_said'),
        'find' => route('admin.frame.find'),
        'icons' => VendorDesign::asset('icons.svg'),
        'counts' => route('admin.frame.counts'),
        'who' => $wdUser->id,
        'orders' => $wdOrders,
        'live' => request()->routeIs('admin.orders.board', 'admin.panel.live'),
        'sound' => $wdOrders && \App\CentralLogics\Helpers::get_business_settings('admin_order_notification', false) ? asset('public/assets/admin/frame/bell.mp3') : null,
        'inbox' => request()->routeIs('admin.message.*'),
        'soundChat' => $wdMay('admin.message.list') ? asset('public/assets/admin/frame/chime.mp3') : null,
        'text' => ['failed' => __('panel.failed'), 'noFile' => __('panel.no_file'), 'liveOne' => __('admin.live_orders_one'), 'live' => __('admin.live_orders'), 'waiting' => __('admin.waiting')],
    ];
@endphp
<nav class="wd-nav" aria-label="{{ __('panel.main_menu') }}">
    <a class="wd-brand" href="{{ route('admin.panel.index') }}">
        <img src="{{ asset('public/assets/admin/frame/logo-' . ($wdArabic ? 'ar' : 'en') . '.png') }}" alt="Waddy" width="52" height="52">
        <span class="wd-label">{{ __('admin.team_name') }}<small>{{ __('admin.team_place') }}</small></span>
    </a>
    @foreach ($wdMenu as $wdEntry)
        <a class="wd-link @unless (in_array($wdEntry['key'], $wdMain, true)) wd-rest @endunless" href="{{ $wdEntry['url'] }}" title="{{ __('admin.' . $wdEntry['key']) }}" @if ($wdEntry['active']) aria-current="page" @endif>
            <span class="wd-pill">{{ $wdIcon($wdEntry['key'] === 'stores' ? 'store' : $wdEntry['key']) }}</span><span class="wd-label">{{ __('admin.' . $wdEntry['key']) }}</span>
            @if ($wdSum = implode(' ', array_filter(array_column($wdEntry['tabs'], 'count'))))<span class="wd-count" data-wd-count="{{ $wdSum }}" hidden></span>@endif
        </a>
    @endforeach
    @if (count($wdMenu) > count($wdMain))
        <button type="button" class="wd-link wd-more" data-wd-open="wd-rest" aria-expanded="false" @if ($wdHere && !in_array($wdHere['key'], $wdMain, true)) aria-current="page" @endif>
            <span class="wd-pill">{{ $wdIcon('more') }}</span><span class="wd-label">{{ __('admin.more') }}</span>
        </button>
    @endif
</nav>
@if (count($wdMenu) > count($wdMain))
    <div class="wd-pop wd-rest-pop" id="wd-rest" hidden>
        @foreach ($wdMenu as $wdEntry)
            @unless (in_array($wdEntry['key'], $wdMain, true))
                <a href="{{ $wdEntry['url'] }}" @if ($wdEntry['active']) aria-current="page" @endif>{{ $wdIcon($wdEntry['key'] === 'stores' ? 'store' : $wdEntry['key']) }}<b>{{ __('admin.' . $wdEntry['key']) }}</b></a>
            @endunless
        @endforeach
    </div>
@endif

<div class="wd-top">
    <div class="wd-bar">
        @if ($wdOrders)
            <a class="wd-status" id="wd-live" data-tone="on" href="{{ route('admin.orders.board') }}"><span class="wd-dot"></span><span id="wd-live-label">{{ __('admin.tab_live') }}</span></a>
        @endif
        <button type="button" class="wd-find" id="wd-find">{{ $wdIcon('search') }}<span>{{ __('admin.search') }}</span><kbd dir="ltr">Ctrl K</kbd></button>
        <div class="wd-tools">
            @if ($wdMay('admin.message.list'))
                <a id="wd-chat" class="wd-tool" href="{{ route('admin.message.list') }}" title="{{ __('panel.messages') }}" aria-label="{{ __('panel.messages') }}" data-unread="{{ __('panel.unread') }}">{{ $wdIcon('chat') }}</a>
            @endif
            @if ($wdLanguages->count() === 1)
                <a class="wd-tool wd-line" href="{{ route('admin.lang', $wdLanguages[0]['code']) }}" lang="{{ $wdLanguages[0]['code'] }}">{{ $wdLanguages[0]['name'] }}</a>
            @endif
            <div class="wd-menu">
                <button type="button" class="wd-tool wd-me" data-wd-open="wd-account" aria-expanded="false" aria-label="{{ __('panel.account') }}">{{ mb_strtoupper(mb_substr(trim((string) $wdUser->f_name) ?: 'W', 0, 1)) }}</button>
                <div class="wd-pop wd-end" id="wd-account" hidden>
                    <p><b>{{ trim("$wdUser->f_name $wdUser->l_name") }}</b><span>{{ $wdUser->email }}</span></p>
                    <a href="{{ route('admin.settings') }}">{{ __('admin.profile') }}</a>
                    @if ($wdConfig['sound'] || $wdConfig['soundChat'])
                        <button type="button" class="wd-switch" id="wd-mute" role="switch" aria-checked="true">{{ __('admin.sounds') }}<i aria-hidden="true"></i></button>
                    @endif
                    @if ($wdLanguages->count() > 1)
                        @foreach ($wdLanguages as $wdLanguage)
                            <a href="{{ route('admin.lang', $wdLanguage['code']) }}">{{ __('panel.language', ['name' => $wdLanguage['name']]) }}</a>
                        @endforeach
                    @endif
                    <a href="{{ route('logout', ['from' => 'admin']) }}">{{ __('panel.sign_out') }}</a>
                </div>
            </div>
        </div>
    </div>
    @if (count($wdHere['tabs'] ?? []) > 1)
        <nav class="wd-tabs" aria-label="{{ __('panel.pages', ['name' => __('admin.' . $wdHere['key'])]) }}">
            @foreach ($wdHere['tabs'] as $wdEach)
                <a href="{{ $wdEach['url'] }}" @if ($wdEach['active']) aria-current="page" @endif>{{ __('admin.tab_' . $wdEach['key']) }}@if ($wdEach['count'])<span class="wd-count" data-wd-count="{{ $wdEach['count'] }}" hidden></span>@endif</a>
            @endforeach
        </nav>
    @endif
</div>
@if (count($wdPages) > 1 || count($wdKinds) > 1)
    <div class="wd-under">
        @if (count($wdPages) > 1)
            <nav class="wd-chips" aria-label="{{ __('panel.pages', ['name' => __('admin.tab_' . $wdTab['key'])]) }}">
                @foreach ($wdPages as $wdPage)
                    <a href="{{ $wdPage['url'] }}" @if ($wdPage['active']) aria-current="page" @endif>{{ __('admin.page_' . $wdPage['key']) }}</a>
                @endforeach
            </nav>
        @endif
        @if (count($wdKinds) > 1)
            <nav class="wd-kinds" aria-label="{{ __('admin.kinds') }}">
                @foreach ($wdKinds as $wdKind)
                    <a href="{{ $wdKind['url'] }}" @if ($wdKind['active']) aria-current="true" @endif>{{ $wdKind['name'] }}</a>
                @endforeach
            </nav>
        @endif
    </div>
@endif

<div class="wd-corner"><div class="wd-new" id="wd-new" role="alert" hidden>{{ $wdIcon('bag') }}<b>{{ __('admin.new_order') }}</b><a href="{{ route('admin.orders.board') }}">{{ __('panel.new_order_open') }}</a><button type="button" aria-label="{{ __('panel.close') }}">{{ $wdIcon('close') }}</button></div>
    @if ($wdMay('admin.message.list'))<div class="wd-new" id="wd-said" role="alert" hidden>{{ $wdIcon('chat') }}<b>{{ __('admin.new_message') }}</b><a href="{{ route('admin.message.list') }}">{{ __('admin.need_answer') }}</a><button type="button" aria-label="{{ __('panel.close') }}">{{ $wdIcon('close') }}</button></div>@endif</div>
<div class="wd-toast" id="wd-toast" role="status" popover="manual" hidden></div>

<dialog class="wd-dialog" id="wd-search" aria-label="{{ __('panel.search') }}">
    <div class="wd-field">
        <input type="search" id="wd-q" autocomplete="off" placeholder="{{ __('admin.search') }}" aria-label="{{ __('admin.search') }}">
        <button type="button" class="wd-tool" data-wd-close aria-label="{{ __('panel.close') }}">{{ $wdIcon('close') }}</button>
    </div>
    <div class="wd-results" id="wd-results">
        @foreach ($wdMenu as $wdEntry)
            @foreach ($wdEntry['tabs'] as $wdEach)
                @foreach ($wdEach['pages'] as $wdPage)
                    <a href="{{ $wdPage['url'] }}" data-words="{{ $wdWords('page_' . $wdPage['key']) }} {{ $wdMore[$wdPage['key']] ?? '' }} {{ $wdWords('tab_' . $wdEach['key']) }} {{ $wdWords($wdEntry['key']) }}">{{ $wdIcon($wdEntry['key'] === 'stores' ? 'store' : $wdEntry['key']) }}<span>{{ __('admin.page_' . $wdPage['key']) }}</span><small>{{ __('admin.tab_' . $wdEach['key']) }}</small></a>
                @endforeach
            @endforeach
        @endforeach
        <a href="{{ route('admin.settings') }}" data-words="{{ $wdWords('profile') }}">{{ $wdIcon('people') }}<span>{{ __('admin.profile') }}</span></a>
        <p hidden>{{ __('panel.search_empty') }}</p>
    </div>
</dialog>
<script type="application/json" id="wd-config">@json($wdConfig)</script>
<script src="{{ VendorDesign::asset('shell.js') }}" defer></script>
<script src="{{ asset('public/assets/admin/frame/frame.js') }}?v={{ @filemtime(public_path('assets/admin/frame/frame.js')) }}" defer></script>
