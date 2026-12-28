{{-- The dashboard's menu and top bar. Needs $store. Used by the light layout and, while pages are redesigned one by one, around the old ones. --}}
@php
    use App\CentralLogics\Helpers;
    use App\Http\Controllers\Vendor\ShellController;
    use App\Support\VendorDesign;
    use App\Support\VendorMenu;

    $wdMenu = VendorMenu::entries($store);
    $wdHere = collect($wdMenu)->firstWhere('active', true);
    $wdName = fn ($key) => __($key === 'products' && $store->module?->module_type === 'food' ? 'panel.menu_food' : "panel.$key");
    $wdUser = Helpers::get_loggedin_user();
    $wdNow = ShellController::current($store);
    $wdCanStatus = Helpers::employee_module_permission_check('store_setup');
    $wdCanOrders = Helpers::employee_module_permission_check('order');
    $wdCanItems = Helpers::employee_module_permission_check('item');
    $wdCanChat = Helpers::employee_module_permission_check('chat');
    $wdUnread = $wdCanChat && \App\Services\StoreHome::unread($store)?->exists();
    $wdLanguages = collect(json_decode(\App\Models\BusinessSetting::where('key', 'system_language')->value('value') ?? '[]', true))
        ->where('status', 1)->where('code', '!=', app()->getLocale())
        ->map(fn ($l) => ['code' => $l['code'], 'name' => ['ar' => 'عربي', 'en' => 'English'][$l['code']] ?? strtoupper($l['code'])])->values();
    $wdIcon = VendorDesign::icon(...);
    // Found in either language, whatever the page is shown in.
    $wdWords = fn ($key) => __("panel.$key", [], 'en') . ' ' . __("panel.$key", [], 'ar');
    $wdOnBoard = request()->routeIs('vendor.order.board');
    $wdLive = \App\Services\StoreRealtime::clientConfig();
    $wdConfig = [
        'csrf' => csrf_token(),
        'said' => session('panel_said'),
        'status' => route('vendor.store-status'),
        'find' => route('vendor.find'),
        'icons' => VendorDesign::asset('icons.svg'),
        // On the live board the same question brings the orders too.
        'ask' => route($wdOnBoard ? 'vendor.order.board.data' : 'vendor.get-store-data'),
        'rings' => $wdCanOrders,
        'board' => $wdOnBoard,
        'chat' => request()->routeIs('vendor.message.list'),
        'orders' => $wdCanOrders ? route('vendor.order.board') : null,
        'home' => route('vendor.dashboard'),
        'store' => $store->id,
        'worker' => VendorDesign::asset('notify-worker.js'),
        'picture' => VendorDesign::asset('mark.png'),
        'live' => $wdCanOrders && $wdLive ? [
            'url' => ($wdLive['scheme'] === 'https' ? 'wss' : 'ws') . "://{$wdLive['host']}:{$wdLive['port']}/app/{$wdLive['key']}?protocol=7&client=js&version=8.4.0",
            'auth' => route('vendor.order.board.live'),
            'channel' => "private-store.$store->id",
        ] : null,
        'sounds' => collect(['bell', 'chime', 'horn', 'ticket', 'classic'])->mapWithKeys(fn ($wdTone) => [$wdTone => VendorDesign::asset("sounds/$wdTone.mp3")]),
        'text' => ['one' => __('panel.new_order_one'), 'many' => __('panel.new_order_many'), 'failed' => __('panel.failed'), 'offline' => __('panel.offline'), 'soundOff' => __('panel.sound_off'), 'noFile' => __('panel.no_file'),
            'close' => __('panel.close'), 'open' => __('panel.note_open'), 'notes' => collect(['none', 'blocked', 'off', 'on', 'do_on', 'do_off', 'hello', 'hello_about'])->mapWithKeys(fn ($wdKey) => [$wdKey => __("panel.notes_$wdKey")])],
    ];
@endphp
<nav class="wd-nav" aria-label="{{ __('panel.main_menu') }}">
    <a class="wd-brand" href="{{ route('vendor.dashboard') }}">
        <img src="{{ VendorDesign::asset(app()->getLocale() === 'ar' ? 'logo-ar.png' : 'logo-en.png') }}" alt="Waddy" width="52" height="52">
        <span class="wd-label">{{ $store->name }}</span>
    </a>
    @foreach ($wdMenu as $wdEntry)
        <a class="wd-link" href="{{ $wdEntry['url'] }}" title="{{ $wdName($wdEntry['key']) }}" @if ($wdEntry['active']) aria-current="page" @endif>
            <span class="wd-pill">{{ $wdIcon($wdEntry['key']) }}</span><span class="wd-label">{{ $wdName($wdEntry['key']) }}</span>
            @if ($wdEntry['key'] === 'orders')<span class="wd-count" id="wd-count" hidden></span>@endif
        </a>
    @endforeach
</nav>

<div class="wd-top">
    <div class="wd-bar">
        <div class="wd-menu">
            <button type="button" class="wd-status" id="wd-status" data-tone="{{ $wdNow['tone'] }}" @if ($wdCanStatus) data-wd-open="wd-statuses" aria-expanded="false" @else disabled @endif>
                <span class="wd-dot"></span><span id="wd-status-label" role="status">{{ $wdNow['label'] }}</span>@if ($wdCanStatus){{ $wdIcon('down') }}@endif
            </button>
            @if ($wdCanStatus)
                <div class="wd-pop" id="wd-statuses" hidden>
                    @foreach (array_keys(ShellController::STATUSES) as $wdStatus)
                        <button type="button" data-wd-status="{{ $wdStatus }}">
                            <b>{{ __("panel.set_$wdStatus") }}</b>
                            <span>{{ __('panel.set_' . rtrim($wdStatus, '0..9') . '_about') }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <button type="button" class="wd-find" id="wd-find">{{ $wdIcon('search') }}<span>{{ __('panel.search') }}</span><kbd dir="ltr">Ctrl K</kbd></button>

        <div class="wd-tools">
            <button type="button" class="wd-tool" id="wd-sound" data-wd-sounds title="{{ __('panel.sounds') }}" aria-label="{{ __('panel.sounds') }}">{{ $wdIcon('sound') }}<span class="wd-label">{{ __('panel.sound') }}</span></button>
            @if ($wdCanChat)
                <a id="wd-chat" class="wd-tool @if ($wdUnread) wd-unread @endif" href="{{ route('vendor.message.list') }}" title="{{ __('panel.messages') }}" aria-label="{{ __($wdUnread ? 'panel.unread' : 'panel.messages') }}">{{ $wdIcon('chat') }}</a>
            @endif
            @if ($wdLanguages->count() === 1)
                <a class="wd-tool wd-line" href="{{ route('vendor.lang', $wdLanguages[0]['code']) }}" lang="{{ $wdLanguages[0]['code'] }}">{{ $wdLanguages[0]['name'] }}</a>
            @endif
            <div class="wd-menu">
                <button type="button" class="wd-tool wd-me" data-wd-open="wd-account" aria-expanded="false" aria-label="{{ __('panel.account') }}">{{ mb_strtoupper(mb_substr(trim((string) $wdUser->f_name) ?: 'W', 0, 1)) }}</button>
                <div class="wd-pop wd-end" id="wd-account" hidden>
                    <p><b>{{ trim("$wdUser->f_name $wdUser->l_name") }}</b><span>{{ $wdUser->email }}</span></p>
                    @if (Helpers::employee_module_permission_check('profile'))
                        <a href="{{ route('vendor.profile.view') }}">{{ __('panel.profile') }}</a>
                    @endif
                    <button type="button" data-wd-sounds>{{ __('panel.sounds') }}</button>
                    @if ($wdLanguages->count() > 1)
                        @foreach ($wdLanguages as $wdLanguage)
                            <a href="{{ route('vendor.lang', $wdLanguage['code']) }}">{{ __('panel.language', ['name' => $wdLanguage['name']]) }}</a>
                        @endforeach
                    @endif
                    <a href="{{ route('logout') }}">{{ __('panel.sign_out') }}</a>
                </div>
            </div>
        </div>
    </div>
    <div class="wd-alert" id="wd-alert" role="alert" hidden><span></span><button type="button">{{ __('panel.sound_fix') }}</button></div>
    @if ($wdHere && count($wdHere['pages']) > 1 && !request()->routeIs('vendor.section'))
        <nav class="wd-tabs" aria-label="{{ __('panel.pages', ['name' => $wdName($wdHere['key'])]) }}">
            @foreach (array_filter($wdHere['pages'], fn ($wdPage) => $wdPage['tab']) as $wdPage)
                <a href="{{ $wdPage['url'] }}" @if ($wdPage['active']) aria-current="page" @endif>{{ __('panel.' . $wdPage['key']) }}</a>
            @endforeach
        </nav>
    @endif
</div>

<div class="wd-corner"><div id="wd-news" role="status" style="display: contents"></div>
<div class="wd-new" id="wd-new" role="alert" hidden>{{ $wdIcon('bag') }}<b></b><a href="{{ route('vendor.order.board') }}">{{ __('panel.new_order_open') }}</a></div></div>
<div class="wd-toast" id="wd-toast" role="status" popover="manual" hidden></div>

<dialog class="wd-dialog" id="wd-search" aria-label="{{ __('panel.search') }}">
    <div class="wd-field">
        <input type="search" id="wd-q" autocomplete="off" placeholder="{{ __('panel.search') }}" aria-label="{{ __('panel.search') }}">
        <button type="button" class="wd-tool" data-wd-close aria-label="{{ __('panel.close') }}">{{ $wdIcon('close') }}</button>
    </div>
    <div class="wd-results" id="wd-results">
        @if ($wdCanStatus)
            @foreach (array_keys(ShellController::STATUSES) as $wdStatus)
                <button type="button" data-wd-status="{{ $wdStatus }}" data-words="{{ $wdWords("set_$wdStatus") }} {{ $wdStatus === 'closed' ? 'shut stop اقفل قفل' : '' }}">{{ $wdIcon('clock') }}<span>{{ __("panel.set_$wdStatus") }}</span><small>{{ __('panel.action') }}</small></button>
            @endforeach
        @endif
        @foreach ($wdMenu as $wdEntry)
            @foreach ($wdEntry['pages'] as $wdPage)
                <a href="{{ $wdPage['url'] }}" data-words="{{ $wdWords($wdPage['key']) }} {{ \Illuminate\Support\Facades\Lang::has('panel.' . $wdPage['key'] . '_about') ? $wdWords($wdPage['key'] . '_about') : $wdWords($wdEntry['key']) }}">{{ $wdIcon($wdEntry['key']) }}<span>{{ __('panel.' . $wdPage['key']) }}</span><small>{{ $wdName($wdEntry['key']) }}</small></a>
            @endforeach
        @endforeach
        @if ($wdCanItems)
            <a hidden data-wd-query="{{ route('vendor.item.list', ['search' => 'QUERY']) }}">{{ $wdIcon('products') }}<span data-text="{{ __('panel.search_product') }}"></span></a>
        @endif
        @if ($wdCanOrders)
            <a hidden data-wd-query="{{ route('vendor.order.list', ['status' => 'all', 'search' => 'QUERY']) }}">{{ $wdIcon('orders') }}<span data-text="{{ __('panel.search_customer') }}"></span></a>
        @endif
        <p hidden>{{ __('panel.search_empty') }}</p>
    </div>
</dialog>
<dialog class="wd-dialog wd-sounds" id="wd-sounds" aria-labelledby="wd-sounds-title">
    <header><h2 id="wd-sounds-title">{{ __('panel.sounds') }}</h2><button type="button" class="wd-tool" data-wd-close aria-label="{{ __('panel.close') }}">{{ $wdIcon('close') }}</button></header>
    <p>{{ __($wdCanOrders ? 'panel.sounds_about' : 'panel.sounds_about_news') }}</p>
    @if ($wdCanOrders)
        <fieldset>
            <legend>{{ __('panel.sound_order') }}</legend>
            @foreach (array_keys($wdConfig['sounds']->all()) as $wdTone)
                <label class="wd-tone"><input type="radio" name="wd-tone" value="{{ $wdTone }}"><b>{{ __("panel.tone_$wdTone") }}</b><span>{{ __("panel.tone_{$wdTone}_about") }}</span></label>
            @endforeach
        </fieldset>
    @endif
    <label class="wd-volume">{{ __('panel.sound_volume') }}<output id="wd-loud"></output><input type="range" id="wd-volume" min="10" max="100" step="10"></label>
    <button type="button" class="wd-press" id="wd-hear">{{ $wdIcon('sound') }}{{ __('panel.sound_hear') }}</button>
    <hr>
    <h3>{{ __('panel.notes') }}</h3>
    <p id="wd-notes-now" role="status"></p>
    <button type="button" class="wd-press" id="wd-notes" hidden></button>
</dialog>
<script type="application/json" id="wd-config">@json($wdConfig)</script>
<script src="{{ VendorDesign::asset('shell.js') }}" defer></script>
<script src="{{ VendorDesign::asset('alerts.js') }}" defer></script>
