{{-- People who want to ride for Waddy (AD-6): one after another, with what to look at first. --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\RiderDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $here = fn (array $with = []) => route('admin.people.riders.applications', array_filter($with + ['show' => $show === 'refused' ? $show : null, 'q' => $typed]));
    $name = $one ? OrderBoard::name($one) : '';
@endphp
@section('title', __('admin.page_riders_new'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as pe">
        <div class="ao-head"><h1>{{ $show === 'waiting' && $rows->total() ? trans_choice('admin.rapp_title', $rows->total(), ['count' => $rows->total()]) : __('admin.page_riders_new') }}</h1></div>
        <div @class(['mo-two', 'mo-open' => $opened])>
            <div class="mo-side"><div class="wh-card mo-list">
                <nav class="as-show mo-show" aria-label="{{ __('admin.riders_which') }}">
                    @foreach (['waiting', 'refused'] as $each)<a href="{{ route('admin.people.riders.applications', $each === 'refused' ? ['show' => $each] : []) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.app_$each") }}</a>@endforeach
                </nav>
                <form class="wp-search mo-find" role="search">@if ($show === 'refused')<input type="hidden" name="show" value="refused">@endif{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.riders_find') }}" aria-label="{{ __('admin.riders_find') }}"></form>
                @if ($rows->isEmpty())
                    <p class="ch-none mo-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72">{{ __($typed !== '' ? 'panel.search_empty' : "admin.rapp_none_$show") }}</p>
                @else
                    <ul>@foreach ($rows as $row)
                        <li><a href="{{ $here(['open' => $row->id, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null]) }}" @if ($one->id === $row->id) aria-current="page" @endif>
                            @include('admin-views.people._face', ['name' => OrderBoard::name($row), 'photo' => RiderDesk::photo($row)])
                            <span><b dir="auto">{{ OrderBoard::name($row) }}</b><small>{{ implode(' · ', array_filter([$row->zone?->display_name ?: $row->zone?->name, StoreOrderBoard::day($row->created_at)])) }}</small></span></a></li>
                    @endforeach</ul>
                    @include('vendor-views.money._pages', ['list' => $rows])
                @endif
            </div></div>
            @if ($one)
                <div class="mo-one">
                    <a class="wb-plain mo-back" href="{{ $here() }}">{{ $icon('down') }}{{ __('admin.chat_back') }}</a>
                    <section class="wh-card" aria-labelledby="pe-name">
                        <header>
                            @include('admin-views.people._face', ['name' => $name, 'photo' => RiderDesk::photo($one)])
                            <div><h2 id="pe-name" dir="auto">{{ $name }}</h2><small>{{ __('admin.app_asked', ['date' => StoreOrderBoard::day($one->created_at)]) }}</small></div>
                            <a class="wb-square" href="tel:{{ $one->phone }}" aria-label="{{ __('panel.call') }}">{{ $icon('call') }}</a>
                        </header>
                        <div class="as-look">
                            @forelse ($look as [$tone, $words])
                                <div class="ao-tip mo-hint" data-tone="{{ $tone }}">{{ $icon('warn') }}<p><b>{{ $words }}</b></p></div>
                            @empty
                                <div class="ao-tip mo-hint" data-tone="">{{ $icon('check') }}<p><b>{{ __('admin.look_fine') }}</b></p></div>
                            @endforelse
                        </div>
                        <dl class="mo-parts">
                            @foreach (array_filter([
                                'admin.col_phone' => $one->phone, 'admin.col_email' => $one->email, 'admin.col_zone' => $one->zone?->display_name ?: $one->zone?->name, 'admin.rd_vehicle' => $one->vehicle?->type,
                                'admin.rd_paper' => in_array($one->identity_type, RiderDesk::PAPERS, true) ? __("admin.paper_id_$one->identity_type") : null, 'admin.rd_number' => $one->identity_number,
                                'admin.rd_pay' => __($one->earning ? 'admin.pay_order' : 'admin.pay_salary'),
                            ]) as $label => $value)<div><dt>{{ __($label) }}</dt><dd><bdi>{{ $value }}</bdi></dd></div>@endforeach
                        </dl>
                        @include('admin-views.people._rider_papers', ['rider' => $one])
                        <div class="mo-do ao-last">
                            <button type="button" class="wb-go" data-show="as-yes">{{ __('admin.app_yes') }}</button>
                            @if ($show === 'waiting')<button type="button" class="wb-plain" data-show="as-no">{{ __('admin.app_no') }}</button>@endif
                        </div>
                        @foreach ($show === 'waiting' ? ['yes', 'no'] : ['yes'] as $say)
                            <form class="wb-ask" id="as-{{ $say }}" action="{{ route('admin.people.riders.decide', $one->id) }}" data-send novalidate hidden>
                                @csrf
                                <input type="hidden" name="yes" value="{{ $say === 'yes' ? 1 : 0 }}">
                                <p>{{ __("admin.rapp_{$say}_sure", ['name' => $name]) }}</p><small>{{ __("admin.rapp_{$say}_about") }}</small>
                                <p class="ao-wrong" role="alert" hidden></p>
                                <div><button class="wb-go">{{ __("admin.app_$say") }}</button><button type="button" class="wb-plain" data-show="as-{{ $say }}">{{ __('panel.cancel') }}</button></div>
                            </form>
                        @endforeach
                    </section>
                </div>
            @endif
        </div>
    </div>
@endsection
