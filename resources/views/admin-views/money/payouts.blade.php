{{-- Payouts to decide (AD-4): the list, and one of them with how it came together. --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\MoneyController;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::exact(...);
    $here = fn (array $with = []) => route('admin.money.payouts', array_filter($with + ['who' => $who, 'show' => $show === 'decided' ? $show : null, 'q' => $typed]));
    $letter = fn (string $name) => mb_strtoupper(mb_substr(trim($name), 0, 1));
    $total = $totals->sum('count');
    $tone = ['', 'paid', 'refused'];
@endphp
@section('title', __('admin.tab_payouts'))
@include('admin-views.money._files')
@section('content')
    <div class="mo" id="ao-list">
        <div class="ao-head">
            <h1>{{ $total ? trans_choice('admin.pay_title', $total, ['count' => $total]) : __('admin.pay_title_none') }}</h1>
            @if ($totals->count() > 1)
                <nav class="ao-seg mo-who" aria-label="{{ __('admin.pay_to') }}">
                    @foreach ($totals as $each => $sum)<a href="{{ route('admin.money.payouts', ['who' => $each]) }}" @if ($each === $who) aria-current="true" @endif>{{ __("admin.pay_{$each}s") }} <b>{{ $sum['count'] }}</b></a>@endforeach
                </nav>
            @endif
        </div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side">
                <div class="wh-card mo-list">
                    <nav class="as-show mo-show" aria-label="{{ __('admin.pay_which') }}">
                        @foreach (['waiting', 'decided'] as $each)<a href="{{ route('admin.money.payouts', array_filter(['who' => $who, 'show' => $each === 'decided' ? $each : null])) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.pay_$each") }}</a>@endforeach
                    </nav>
                    <form class="wp-search mo-find" action="{{ route('admin.money.payouts') }}" role="search">
                        <input type="hidden" name="who" value="{{ $who }}"><input type="hidden" name="show" value="{{ $show }}">
                        {{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __("admin.pay_find_$who") }}" aria-label="{{ __("admin.pay_find_$who") }}">
                    </form>
                    @if ($rows->isEmpty())
                        <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.pay_none_$show") }}</p>
                    @else
                        <ul>
                            @foreach ($rows as $row)
                                @php($tag = collect($hints[$row['key']] ?? [])->firstWhere('tag'))
                                <li data-key="{{ $row['key'] }}"><a href="{{ $here(['open' => $row['key'], 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one && $one['key'] === $row['key']) aria-current="page" @endif>
                                    <i class="ao-letter" aria-hidden="true">{{ $letter($row['name']) }}</i>
                                    <span><b dir="auto">{{ $row['name'] }}</b><small>{{ $row['kind'] === 'balance' ? __('admin.pay_balance') : StoreOrderBoard::day($row['at']) }}@if ($row['kind'] === 'line') · {{ __('admin.pay_auto') }}@endif</small></span>
                                    <span class="mo-sum"><b>{{ $cash($row['amount']) }}</b>@if ($row['state'])<em class="wm-state" data-state="{{ $tone[$row['state']] }}">{{ __("admin.pay_state_$row[state]") }}</em>@elseif ($tag)<em class="wm-state">{{ $tag['tag'] }}</em>@endif</span>
                                </a></li>
                            @endforeach
                        </ul>
                        @include('vendor-views.money._pages', ['list' => $rows])
                        <a class="wm-a mo-file" href="{{ route('admin.money.payouts.file', array_filter(['who' => $who, 'show' => $show, 'q' => $typed])) }}">{{ $icon('doc') }}{{ __('admin.pay_file') }}</a>
                    @endif
                </div>
                @if ($show === 'waiting' && $automatic->count > 1)
                    <section class="wh-card mo-auto">
                        <h2>{{ __('admin.pay_auto_title', ['count' => $automatic->count, 'amount' => $cash($automatic->sum)]) }}</h2>
                        <p>{{ __('admin.pay_auto_about') }}</p>
                        <button type="button" class="wb-plain" data-act="{{ route('admin.money.payouts.sent') }}" data-ask="{{ __('admin.pay_auto_sure', ['count' => $automatic->count, 'amount' => $cash($automatic->sum)]) }}" data-body="{{ json_encode(['who' => $who, 'seen' => MoneyController::seen($automatic)]) }}">{{ __('admin.pay_auto_go') }}</button>
                    </section>
                @endif
            </div>

            @if ($one)
                <div class="mo-one" data-key="one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="mo-name">
                        <header>
                            <i class="ao-letter" aria-hidden="true">{{ $letter($one['name']) }}</i>
                            <div><h2 id="mo-name" dir="auto">{{ $one['name'] }}</h2><small>{{ $one['kind'] === 'balance' ? __('admin.pay_balance') : StoreOrderBoard::day($one['at']) }}@if ($one['list']) · {{ __('admin.pay_auto') }} <bdi>#{{ $one['list'] }}</bdi>@endif</small></div>
                            @if ($one['phone'])<a class="wb-square" href="tel:{{ $one['phone'] }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>@endif
                            @php($page = $who === 'rider' ? 'admin.users.delivery-man.preview' : 'admin.stores.show')
                            @if ($one['person'] && AdminAccess::can($page))<a class="wb-plain" href="{{ route($page, $one['person']->id) }}">{{ __($who === 'rider' ? 'admin.pay_open_rider' : 'admin.open_store') }}</a>@endif
                        </header>
                        <p class="mo-asks">{{ __(['request' => 'admin.pay_asks', 'line' => 'admin.pay_auto_for', 'balance' => 'admin.pay_can', 'given' => 'admin.pay_got'][$one['kind']]) }}<strong>{{ $cash($one['amount']) }}</strong></p>
                        @foreach ($one['hints'] as $hint)
                            <div class="ao-tip mo-hint" data-tone="{{ $hint['tone'] }}">{{ $icon($hint['tone'] ? 'warn' : 'tip') }}<p><b>{{ $hint['title'] }}</b><span>{{ $hint['about'] }}</span></p></div>
                        @endforeach
                        @if ($one['state'])
                            <div class="ao-tip mo-hint" data-tone="{{ $one['state'] === 2 ? 'bad' : '' }}">{{ $icon($one['state'] === 2 ? 'close' : 'check') }}<p><b>{{ __("admin.pay_state_$one[state]") }}@if ($one['by']) · {{ __('admin.pay_by', ['name' => $one['by']]) }}@endif</b>@if ($one['note'])<span dir="auto">{{ $one['note'] }}</span>@endif @if ($one['way'])<span dir="auto">{{ $one['way'] }}</span>@endif</p></div>
                        @elseif ($one['kind'] === 'balance')
                            <form class="mo-give" data-act="{{ route('admin.money.payouts.give') }}">
                                <input type="hidden" name="id" value="{{ $one['id'] }}"><input type="hidden" name="once" value="{{ \Illuminate\Support\Str::uuid() }}">
                                @include('admin-views.money._amount', ['amount' => rtrim(rtrim(number_format($one['amount'], 2, '.', ''), '0'), '.')])
                                <button class="wb-go">{{ __('admin.pay_give') }}</button>
                                <small>{{ __('admin.pay_most', ['amount' => $cash($one['most'])]) }}</small>
                            </form>
                        @else
                            <div class="mo-do ao-last">
                                <button type="button" class="wb-go" data-show="mo-sure" @disabled(!$one['may'])>{{ __('admin.pay_approve') }}</button>
                                <button type="button" class="wb-plain" data-show="mo-no">{{ __('admin.pay_refuse') }}</button>
                            </div>
                            <form class="wb-ask" id="mo-sure" data-act="{{ route('admin.money.payouts.decide') }}" hidden>
                                <input type="hidden" name="who" value="{{ $who }}"><input type="hidden" name="payout" value="{{ $one['key'] }}"><input type="hidden" name="pay" value="1">
                                <p>{{ __('admin.pay_sure', ['amount' => $cash($one['amount']), 'name' => $one['name']]) }}</p>
                                <small>{{ __('admin.pay_sure_about') }}</small>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __('admin.pay_yes') }}</button><button type="button" class="wb-plain" data-show="mo-sure">{{ __('panel.cancel') }}</button></div>
                            </form>
                            <form class="wb-ask" id="mo-no" data-act="{{ route('admin.money.payouts.decide') }}" hidden>
                                <input type="hidden" name="who" value="{{ $who }}"><input type="hidden" name="payout" value="{{ $one['key'] }}"><input type="hidden" name="pay" value="0">
                                <p>{{ __('admin.payno_title') }}</p>
                                @if ($one['kind'] === 'request')
                                    <label>{{ __('admin.payno_label') }}<select name="reason" data-other>@foreach ($reasons as $reason)<option value="{{ $reason }}">{{ __("admin.payno_$reason") }}</option>@endforeach<option value="">{{ __('admin.payno_other') }}</option></select></label>
                                    <input name="other" maxlength="180" aria-label="{{ __('admin.payno_other') }}" placeholder="{{ __('admin.payno_other_about') }}" hidden disabled required>
                                @endif
                                <small>{{ __($one['kind'] === 'request' ? 'admin.payno_about' : 'admin.payno_about_auto') }}</small>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __('admin.pay_refuse') }}</button><button type="button" class="wb-plain" data-show="mo-no">{{ __('panel.cancel') }}</button></div>
                            </form>
                        @endif
                    </section>
                    @if ($one['sum'])
                        <section class="wh-card"><h2>{{ __('admin.sum_title') }}</h2>
                            <dl class="mo-parts">@foreach ($one['sum'] as [$label, $amount, $strong])<div @if ($strong) class="mo-strong" @endif><dt>{{ $label }}</dt><dd>{{ $cash($amount) }}</dd></div>@endforeach</dl>
                        </section>
                    @endif
                    @if ($one['kind'] !== 'given')
                        <section class="wh-card"><h2>{{ __('admin.pay_where') }}</h2>
                            @if ($one['to'][0] || $one['to'][1])
                                <dl class="mo-parts">@if ($one['to'][0])<div><dt>{{ __('admin.pay_way') }}</dt><dd dir="auto">{{ $one['to'][0] }}</dd></div>@endif
                                    @foreach ($one['to'][1] as $label => $value)<div><dt>{{ $label }}</dt><dd><bdi>{{ $value }}</bdi>@if (preg_match('/^[\w\s+\-]{6,}$/', $value) && preg_match('/\d{4}/', $value))<button type="button" class="wm-a" data-copy="{{ $value }}" data-copied="{{ __('admin.copied') }}">{{ __('admin.copy') }}</button>@endif</dd></div>@endforeach</dl>
                            @else
                                <p class="wm-none">{{ __('admin.pay_nowhere') }}</p>
                            @endif
                        </section>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endsection
