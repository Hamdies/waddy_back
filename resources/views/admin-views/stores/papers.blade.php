{{-- Papers and bank details to check (AD-5): the file beside what is written on it. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PaperDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.stores.papers', array_filter($with + ['show' => $show === 'decided' ? $show : null, 'q' => $typed]));
@endphp
@section('title', __('admin.tab_papers'))
@include('admin-views.stores._files')
@section('content')
    <div class="mo as">
        <div class="ao-head"><h1>{{ $show === 'waiting' && $rows->total() ? trans_choice('admin.paper_title', $rows->total(), ['count' => $rows->total()]) : __('admin.tab_papers') }}</h1></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.stores_which') }}">
                    @foreach (['waiting', 'decided'] as $each)<a href="{{ route('admin.stores.papers', $each === 'decided' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.paper_$each") }}</a>@endforeach
                </nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'decided')<input type="hidden" name="show" value="decided">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.stores_find') }}" aria-label="{{ __('admin.stores_find') }}"></form>
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.paper_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)
                        <li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one['paper']->id === $row->id) aria-current="page" @endif>
                            @include('admin-views.stores._logo', ['name' => (string) $row->store?->name, 'logo' => $row->store?->getRawOriginal('logo') ? $row->store->logo_full_url : null])
                            <span><b dir="auto">{{ $row->store?->name }}</b><small>{{ PaperDesk::name($row) }} · {{ StoreOrderBoard::day($row->created_at) }}</small></span>
                            @if ($row->status !== 'pending')<span class="mo-sum"><em class="wm-state" data-state="{{ $row->status === 'verified' ? 'paid' : 'refused' }}">{{ __("admin.paper_is_$row->status") }}</em></span>@endif</a></li>
                    @endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)
                <div class="mo-one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="as-name">
                        <header>
                            <div><h2 id="as-name">{{ $one['name'] }}</h2><small><bdi>{{ $one['paper']->store?->name }}</bdi> · {{ $one['when'] }}</small></div>
                            <a class="wb-plain" href="{{ route('admin.stores.show', [$one['paper']->store_id, 'papers']) }}">{{ __('admin.pay_open_store') }}</a>
                        </header>
                        <div @class(['as-paper', 'as-alone' => !$one['file']])>
                            @if ($one['picture'])
                                <a class="as-file" href="{{ $one['file'] }}" target="_blank" rel="noopener"><img src="{{ $one['file'] }}" alt="{{ $one['name'] }}"></a>
                            @elseif ($one['file'])
                                <a class="as-file as-doc" href="{{ $one['file'] }}" target="_blank" rel="noopener">{{ $icon('doc') }}{{ __('admin.paper_open') }}</a>
                            @endif
                            <form action="{{ route('admin.stores.paper', $one['paper']->id) }}" data-send novalidate class="as-read">
                                @csrf
                                <input type="hidden" name="yes" value="1">
                                @if ($one['now'])<div class="ao-tip mo-hint" data-tone="warm">{{ $icon('money') }}<p><b>{{ __('admin.paper_bank_now') }}</b><span dir="auto">{{ implode(' · ', $one['now']) }}</span></p></div>@endif
                                @foreach ([['number', $one['bank'] ? 'paper_account' : 'paper_number', $one['number'], 100], ['issued_by', $one['bank'] ? 'paper_bank' : 'paper_issuer', $one['issuer'], 150], ['holder_name', 'paper_holder', $one['holder'], 150]] as [$field, $label, $value, $most])
                                    <label class="wm-field"><span>{{ __("admin.$label") }}</span><input name="{{ $field }}" value="{{ $value }}" maxlength="{{ $most }}" autocomplete="off" dir="auto" @readonly(!$one['waits'])></label>
                                @endforeach
                                @if ($one['ends'])<label class="wm-field"><span>{{ __('admin.paper_until') }}</span><input type="date" name="expires_at" value="{{ $one['day'] }}" @if ($one['waits']) min="{{ now()->addDay()->toDateString() }}" @endif @readonly(!$one['waits'])></label>@endif
                                <p class="ao-wrong" role="alert" hidden></p>
                                @if ($one['waits'])
                                    <div class="mo-do ao-last"><button class="wb-go">{{ __('admin.paper_yes') }}</button><button type="button" class="wb-plain" data-show="as-no">{{ __('admin.app_no') }}</button></div>
                                    <small class="as-count">{{ __($one['bank'] ? 'admin.paper_yes_bank' : 'admin.paper_yes_about') }}</small>
                                @else
                                    <div class="ao-tip mo-hint" data-tone="{{ $one['paper']->status === 'rejected' ? 'bad' : '' }}">{{ $icon($one['paper']->status === 'rejected' ? 'close' : 'check') }}<p><b>{{ __("admin.paper_is_{$one['paper']->status}") }}@if ($one['by']) · {{ __('admin.pay_by', ['name' => $one['by']]) }}@endif</b>@if ($one['paper']->note)<span dir="auto">{{ $one['paper']->note }}</span>@endif</p></div>
                                @endif
                            </form>
                        </div>
                        @if ($one['waits'])
                            <form class="wb-ask" id="as-no" action="{{ route('admin.stores.paper', $one['paper']->id) }}" data-send novalidate hidden>
                                @csrf
                                <input type="hidden" name="yes" value="0">
                                <p>{{ __('admin.paperno_title') }}</p>
                                <label>{{ __('admin.payno_label') }}<select name="reason" data-other>@foreach ($reasons as $reason)<option value="{{ $reason }}">{{ __("admin.paperno_$reason") }}</option>@endforeach<option value="">{{ __('admin.payno_other') }}</option></select></label>
                                <input name="other" maxlength="400" aria-label="{{ __('admin.payno_other') }}" placeholder="{{ __('admin.payno_other_about') }}" hidden disabled>
                                <small>{{ __('admin.paperno_about') }}</small>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __('admin.app_no') }}</button><button type="button" class="wb-plain" data-show="as-no">{{ __('panel.cancel') }}</button></div>
                            </form>
                        @endif
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection
