{{-- The chat with Waddy support; old chats with customers and riders can be read (RD-7). --}}
@extends('layouts.vendor.next')

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $other = $open ? null : ($chat->sender_id === $me ? $chat->receiver : $chat->sender);
    $named = fn ($who) => trim("{$who?->f_name} {$who?->l_name}") ?: __('panel.customer');
    $title = $open ? __('panel.chat_support') : $named($other);
@endphp

@section('title', __('panel.messages'))

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('chat.css') }}">
@endpush
@push('scripts')
    <script src="{{ VendorDesign::asset('chat.js') }}" defer></script>
@endpush

@section('content')
    <div class="wp-head"><h1>{{ __('panel.messages') }}</h1></div>
    <div @class(['ch', 'ch-alone' => $old->isEmpty()])>
        @if ($old->isNotEmpty())
            <nav class="wh-card ch-list" aria-label="{{ __('panel.messages') }}">
                <a href="{{ route('vendor.message.list') }}" @if ($open) aria-current="page" @endif><img src="{{ VendorDesign::asset('mark.png') }}" alt="" width="44" height="44"><span><b>{{ __('panel.chat_support') }}</b><small>{{ __('panel.chat_support_about') }}</small></span></a>
                <h2>{{ __('panel.chat_old') }}</h2>
                @foreach ($old as $one)
                    <a href="{{ route('vendor.message.list', ['conversation' => $one->id]) }}" @if ($chat?->id === $one->id) aria-current="page" @endif><i aria-hidden="true">{{ mb_strtoupper(mb_substr($named($one->other), 0, 1)) }}</i><span><b dir="auto">{{ $named($one->other) }}</b><small dir="auto">{{ $one->last_message->message ?: __('panel.need_message_photo') }}</small></span></a>
                @endforeach
            </nav>
        @endif
        <section class="wh-card ch-chat" aria-labelledby="ch-name">
            <header>
                @if ($open)<img src="{{ VendorDesign::asset('mark.png') }}" alt="" width="44" height="44">@endif
                <div><h2 id="ch-name" dir="auto">{{ $title }}</h2><p class="wg-small">{{ __($open ? 'panel.chat_support_about' : 'panel.chat_old_about') }}</p></div>
                @if (!$open && $other?->phone)<a class="wp-plain" href="tel:{{ $other->phone }}">{{ $icon('call') }}{{ __('panel.call') }}</a>@endif
            </header>
            <div class="ch-scroll" tabindex="0" role="log" aria-label="{{ $title }}">
                @if ($more)<a class="wp-link ch-more" href="{{ request()->fullUrlWithQuery(['before' => $more]) }}">{{ __('panel.chat_older') }}</a>@endif
                <p class="ch-none" @if ($messages->isNotEmpty()) hidden @endif><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __('panel.chat_none') }}</p>
                <ul id="ch-messages" @if ($open && !request('before')) data-news="{{ route('vendor.message.news') }}" @endif>@include('vendor-views.messages._messages')</ul>
                @if (request('before'))<a class="wp-link ch-more" href="{{ request()->fullUrlWithoutQuery('before') }}">{{ __('panel.chat_newest') }}</a>@endif
            </div>
            @if ($open && !request('before'))
                <form class="ch-write" action="{{ route('vendor.message.store') }}" data-many="{{ __('panel.chat_photos_many', ['max' => \App\Services\StoreSupportChat::PHOTOS]) }}" data-most="{{ \App\Services\StoreSupportChat::PHOTOS }}">
                    <div class="ch-picked" hidden></div>
                    <p class="wp-wrong" role="alert" hidden></p>
                    <label class="wp-plain ch-photo" title="{{ __('panel.chat_photo_add') }}">{{ $icon('camera') }}<input type="file" accept="image/*" multiple aria-label="{{ __('panel.chat_photo_add') }}"></label>
                    <textarea name="reply" rows="1" maxlength="2000" dir="auto" placeholder="{{ __('panel.chat_write') }}" aria-label="{{ __('panel.chat_write') }}"></textarea>
                    <button class="wp-go">{{ __('panel.chat_send') }}</button>
                </form>
            @endif
        </section>
    </div>
@endsection
