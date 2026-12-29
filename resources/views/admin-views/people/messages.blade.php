{{-- Messages from the contact form of Waddy's website (AD-6): the list, and one of them with the answer. --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.people.messages', array_filter($with + ['show' => $show === 'done' ? $show : null, 'q' => $typed]));
@endphp
@section('title', __('admin.page_contact'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ $waiting ? trans_choice('admin.web_title', $waiting, ['count' => $waiting]) : __('admin.page_contact') }}</h1></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.web_which') }}">
                    @foreach (['waiting', 'done'] as $each)<a href="{{ route('admin.people.messages', $each === 'done' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.web_show_$each") }}</a>@endforeach
                </nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'done')<input type="hidden" name="show" value="done">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.web_find') }}" aria-label="{{ __('admin.web_find') }}"></form>
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.web_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)
                        <li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one->id === $row->id) aria-current="page" @endif>
                            @include('admin-views.people._face', ['name' => (string) $row->name, 'photo' => null])
                            <span><b dir="auto">{{ $row->name }}</b><small dir="auto">{{ $row->subject }}</small><small>{{ StoreOrderBoard::day($row->created_at) }}</small></span></a></li>
                    @endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)
                <div class="mo-one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="pe-name">
                        <header>
                            @include('admin-views.people._face', ['name' => (string) $one->name, 'photo' => null])
                            <div><h2 id="pe-name" dir="auto">{{ $one->name }}</h2><small><bdi dir="ltr">{{ $one->email }}</bdi> · {{ StoreOrderBoard::day($one->created_at) }}</small></div>
                            @if ($said['phone'])<a class="wb-square" href="tel:{{ $said['phone'] }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                        </header>
                        <h3 class="pe-subject" dir="auto">{{ $one->subject }}</h3>
                        <p class="pe-words" dir="auto">{{ $said['words'] }}</p>
                        @if ($said['phone'] || $said['order'])<dl class="mo-parts">
                            @if ($said['phone'])<div><dt>{{ __('panel.phone') }}</dt><dd><bdi dir="ltr">{{ $said['phone'] }}</bdi></dd></div>@endif
                            @if ($said['order'])<div><dt>{{ __('admin.col_order') }}</dt><dd>@if (AdminAccess::can('admin.orders.show'))<a class="wm-a" href="{{ route('admin.orders.show', $said['order']) }}"><bdi>#{{ $said['order'] }}</bdi></a>@else<bdi>#{{ $said['order'] }}</bdi>@endif</dd></div>@endif
                        </dl>@endif
                        @if ($said['reply'])<div class="ao-tip mo-hint" data-tone="">{{ $icon('check') }}<p><b>{{ __('admin.web_answered') }}</b><span class="pe-words" dir="auto">{{ $said['reply']['words'] }}</span></p></div>@endif
                        @if ($mail && $one->email)
                            <form class="as-stack pe-gap" action="{{ route('admin.people.messages.reply', $one->id) }}" data-send novalidate>
                                @csrf
                                <label class="wm-field"><span>{{ __('admin.web_subject') }}</span><input name="subject" maxlength="190" dir="auto" value="{{ mb_substr('Re: ' . $one->subject, 0, 190) }}"></label>
                                <label class="wm-field"><span>{{ __('admin.web_reply') }}</span><textarea name="words" rows="5" maxlength="5000" dir="auto"></textarea><small>{{ __('admin.web_reply_about', ['email' => $one->email]) }}</small></label>
                                <p class="wp-wrong" role="alert" hidden></p>
                                <button class="wp-go">{{ $icon('send') }}{{ __('admin.web_send') }}</button>
                            </form>
                        @elseif ($one->email)
                            <p class="pe-off">{{ __('admin.web_mail_off') }}</p>
                            <a class="wb-plain" href="mailto:{{ $one->email }}?subject={{ rawurlencode('Re: ' . $one->subject) }}">{{ __('admin.web_own_mail') }}</a>
                        @endif
                        <form class="as-stack pe-note" action="{{ route('admin.people.messages.set', $one->id) }}" data-send novalidate>
                            @csrf<input type="hidden" name="done" value="{{ $one->seen ? 0 : 1 }}">
                            <label class="wm-field"><span>{{ __('admin.web_note') }}</span><input name="note" maxlength="250" dir="auto" value="{{ $said['note'] }}" placeholder="{{ __('admin.web_note_about') }}"></label>
                            <p class="wp-wrong" role="alert" hidden></p>
                            <button class="wb-plain">{{ __($one->seen ? 'admin.web_set_again' : 'admin.web_set_done') }}</button>
                        </form>
                        <form class="pe-drop" action="{{ route('admin.people.messages.drop', $one->id) }}" data-send data-ask="{{ __('admin.web_drop_ask', ['name' => $one->name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('admin.web_drop') }}</button></form>
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection
