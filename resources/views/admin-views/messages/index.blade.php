{{-- Support (AD-3): one inbox for customers, stores and riders. The chat works like the store dashboard's (chat.js). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\SupportInbox;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $kinds = ['customer' => 'people', 'store' => 'store', 'rider' => 'rider'];
    $here = fn (array $with) => route('admin.message.list', array_filter($with + ['show' => $filter['show'], 'who' => $filter['who'], 'q' => $filter['q']]));
    $open = $chat || $about;
    $name = $one['name'] ?? $about['name'] ?? '';
    $kind = $one['kind'] ?? $about['kind'] ?? null;
    $orders = AdminAccess::can('admin.orders.panel');
    $config = ['panel' => route('admin.orders.panel', 'ID'), 'text' => ['undo' => __('admin.undo')]];
@endphp
@section('title', __('admin.tab_support'))
@include('admin-views.orders._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('chat.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/support/support.css') }}?v={{ @filemtime(public_path('assets/admin/support/support.css')) }}">
@endpush
@section('content')
    <div class="ao-head as-head">
        <h1>{{ __('admin.tab_support') }}</h1>
        <nav class="ao-seg" aria-label="{{ __('admin.chat_from') }}">
            <a href="{{ $here(['who' => null]) }}" @unless ($filter['who']) aria-current="true" @endunless>{{ __('admin.kind_all') }}</a>
            @foreach ($kinds as $each => $_)<a href="{{ $here(['who' => $each]) }}" @if ($filter['who'] === $each) aria-current="true" @endif>{{ __("admin.chats_$each") }}</a>@endforeach
        </nav>
        <form class="as-find" action="{{ route('admin.message.list') }}" role="search">
            <input type="hidden" name="show" value="all">@if ($filter['who'])<input type="hidden" name="who" value="{{ $filter['who'] }}">@endif
            {{ $icon('search') }}<input type="search" name="q" value="{{ $filter['q'] }}" maxlength="80" placeholder="{{ __('admin.chat_find') }}" aria-label="{{ __('admin.chat_find') }}">
        </form>
    </div>
    <div @class(['as', 'as-open' => $open])>
        <div class="wh-card as-list" id="ao-list">
            <nav class="as-show" aria-label="{{ __('admin.chat_which') }}">
                @foreach (['waiting', 'mine', 'all'] as $each)<a href="{{ $here(['show' => $each]) }}" @if ($filter['show'] === $each) aria-current="page" @endif>{{ __("admin.chats_$each") }}@if ($each === 'waiting' && $waiting) <b>{{ $waiting }}</b>@endif</a>@endforeach
            </nav>
            @if ($rows->isEmpty())
                <p class="ch-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($filter['q'] !== '' ? 'admin.chats_none_found' : 'admin.chats_none_' . $filter['show']) }}</p>
            @else
                <ul>
                    @foreach ($rows as $row)
                        <li data-key="chat-{{ $row['id'] }}"><a href="{{ $here(['chat' => $row['id'], 'page' => $chats->currentPage() > 1 ? $chats->currentPage() : null]) }}" @if ($chat?->id === $row['id']) aria-current="page" @endif @class(['as-waits' => $row['waits']])>
                            <i title="{{ __("admin.find_$row[kind]") }}">{{ $icon($kinds[$row['kind']]) }}</i>
                            <span class="as-top"><b dir="auto">{{ $row['name'] }}</b><time title="{{ $row['day'] }}">{{ $row['when'] }}</time></span>
                            <span class="as-top"><small dir="auto">@if ($row['mine']){{ __('admin.chat_you') }} @endif{{ mb_strimwidth($row['text'], 0, 90, '…') }}</small>@if ($row['important'])<em>{{ __('admin.chat_important') }}</em>@elseif ($row['done'])<em class="as-done">{{ __('admin.chat_done') }}</em>@endif</span>
                        </a></li>
                    @endforeach
                </ul>
                @if ($old > 1)
                    <button type="button" class="wb-plain as-old" data-act="{{ route('admin.message.close-old') }}" data-ask="{{ __('admin.chat_old_sure', ['count' => $old]) }}">{{ __('admin.chat_old', ['count' => $old]) }}</button>
                @endif
                @if ($chats->hasPages())
                    <nav class="as-pages">
                        @if ($chats->previousPageUrl())<a class="wb-plain" rel="prev" href="{{ $chats->previousPageUrl() }}">{{ __('panel.previous_page') }}</a>@endif
                        @if ($chats->nextPageUrl())<a class="wb-plain" rel="next" href="{{ $chats->nextPageUrl() }}">{{ __('panel.next_page') }}</a>@endif
                    </nav>
                @endif
            @endif
        </div>

        @if ($open)
            <section class="wh-card ch-chat" aria-labelledby="ch-name">
                <header>
                    <a class="wb-square as-back" href="{{ $here([]) }}" aria-label="{{ __('admin.chat_back') }}">{{ $icon('down') }}</a>
                    <div><h2 id="ch-name" dir="auto">{{ $name }}</h2><p>{{ __("admin.find_$kind") }}@if ($about['phone'] ?? null) · <bdi>{{ $about['phone'] }}</bdi>@endif</p></div>
                    @if ($about['phone'] ?? null)<a class="wb-plain" href="tel:{{ $about['phone'] }}">{{ $icon('call') }}<span>{{ __('panel.call') }}</span></a>@endif
                    @if ($about)<button type="button" class="wb-square as-more" aria-expanded="false" aria-controls="as-about" aria-label="{{ __('admin.chat_about') }}">{{ $icon('more') }}</button>@endif
                </header>
                <div class="ch-scroll" tabindex="0" role="log" aria-label="{{ $name }}">
                    @if ($older)<a class="wm-a ch-more" href="{{ request()->fullUrlWithQuery(['before' => $older]) }}">{{ __('panel.chat_older') }}</a>@endif
                    <p class="ch-none" @if ($messages->isNotEmpty()) hidden @endif><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('admin.chat_first', ['name' => $name]) }}</p>
                    <ul id="ch-messages" @if ($chat && !$before) data-news="{{ route('admin.message.news', $chat->id) }}" @endif>@include('admin-views.messages._messages')</ul>
                    @if ($before)<a class="wm-a ch-more" href="{{ request()->fullUrlWithoutQuery('before') }}">{{ __('panel.chat_newest') }}</a>@endif
                </div>
                @unless ($before)
                    <form class="ch-write" action="{{ route('admin.message.send') }}" data-many="{{ __('panel.chat_photos_many', ['max' => SupportInbox::PHOTOS]) }}" data-most="{{ SupportInbox::PHOTOS }}">
                        @if ($chat)<input type="hidden" name="chat" value="{{ $chat->id }}">@else<input type="hidden" name="kind" value="{{ $about['kind'] }}"><input type="hidden" name="id" value="{{ $about['id'] }}">@endif
                        <div class="ch-picked" hidden></div>
                        <p class="ao-wrong" role="alert" hidden></p>
                        <label class="wb-plain ch-photo" title="{{ __('panel.chat_photo_add') }}">{{ $icon('camera') }}<input type="file" accept="image/*" multiple aria-label="{{ __('panel.chat_photo_add') }}"></label>
                        <textarea name="reply" rows="1" maxlength="2000" dir="auto" placeholder="{{ __('admin.chat_write', ['name' => $name]) }}" aria-label="{{ __('admin.chat_write', ['name' => $name]) }}"></textarea>
                        <button class="wb-go wp-go">{{ __('panel.chat_send') }}</button>
                    </form>
                @endunless
            </section>
            @if ($about)
                <aside class="wh-card as-about" id="as-about" aria-label="{{ __('admin.chat_about') }}">
                    @if ($chat)
                        <div class="as-set" data-set="{{ route('admin.message.set', $chat->id) }}">
                            <button type="button" class="{{ $one['waits'] ? 'wb-go' : 'wb-plain' }}" data-set-to='{"done":{{ $one['done'] ? 0 : 1 }}}'>{{ __($one['done'] ? 'admin.chat_open_again' : 'admin.chat_mark_done') }}</button>
                            <button type="button" class="wb-plain" data-set-to='{"important":{{ $one['important'] ? 0 : 1 }}}' aria-pressed="{{ $one['important'] ? 'true' : 'false' }}">{{ $icon('star') }}{{ __('admin.chat_important') }}</button>
                            <label>{{ __('admin.chat_who') }}<select name="assignee"><option value="">{{ __('admin.chat_nobody') }}</option>@foreach ($team as $id => $person)<option value="{{ $id }}" @selected($id === $one['assignee'])>{{ $person }}</option>@endforeach</select></label>
                        </div>
                    @endif
                    @if ($orders)
                        <h3>{{ __("admin.chat_orders_$kind") }}</h3>
                        @forelse ($about['orders'] as $order)
                            <a class="as-row" href="{{ route('admin.orders.show', $order['id']) }}" data-open="{{ $order['id'] }}"><span><b dir="auto">{{ $order['store'] ?? '#' . $order['id'] }}</b><small>@if ($order['store'])<bdi>#{{ $order['id'] }}</bdi> · @endif{{ $order['when'] }}</small></span><span class="as-when"><b>{{ $order['amount'] }}</b><em @class(['as-done' => !$order['running']])>{{ $order['state'] }}</em></span></a>
                        @empty
                            <p>{{ __('admin.chat_no_orders') }}</p>
                        @endforelse
                    @endif
                    @if ($about['page'] && AdminAccess::can($about['page'][0]))<a class="wb-plain" href="{{ route(...$about['page']) }}">{{ __('admin.open_page') }}</a>@endif
                </aside>
            @endif
        @else
            <section class="wh-card as-none"><p class="ch-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="88">{{ __('admin.chat_choose') }}</p></section>
        @endif
    </div>
    @if ($orders)<dialog class="wb-side" id="ao-side" aria-label="{{ __('panel.order') }}"></dialog>@endif
@endsection
@push('scripts')
    <script type="application/json" id="ao-config">@json($config)</script>
    @if ($open)<script src="{{ VendorDesign::asset('chat.js') }}" defer></script>@endif
    <script src="{{ asset('public/assets/admin/support/support.js') }}?v={{ @filemtime(public_path('assets/admin/support/support.js')) }}" defer></script>
@endpush
