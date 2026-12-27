@extends('layouts.vendor.next')

@section('title', __('panel.orders'))

@php
    use App\Support\VendorDesign;
    $boardConfig = [
        'show' => route('vendor.order.board.show', 'ID'),
        'step' => route('vendor.order.board.step', 'ID'),
        'receipt' => route('vendor.order.board.receipt', 'ID'),
        'seen' => route('vendor.order.board.seen'),
        'amount' => route('vendor.order.update-order-amount'),
        'text' => collect(['live', 'checking', 'now', 'min', 'hour', 'left', 'late', 'forgotten', 'sent'])->mapWithKeys(fn ($key) => [$key => __("panel.board_$key")]),
    ];
@endphp

@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('board.css') }}">
@endpush

@section('content')
    <div class="wb-head">
        <h1>{{ __('panel.orders') }}</h1>
        <span class="wb-live" id="wb-live" role="status"><i class="wd-dot"></i><span>{{ __('panel.board_checking') }}</span></span>
        <label class="wb-switch"><input type="checkbox" id="wb-auto"><i></i>{{ __('panel.board_auto_print') }}</label>
        <button type="button" class="wb-plain" id="wb-kitchen" aria-pressed="false" data-on="{{ __('panel.board_kitchen_off') }}" data-off="{{ __('panel.board_kitchen') }}">{{ VendorDesign::icon('full') }}<span>{{ __('panel.board_kitchen') }}</span></button>
    </div>

    <a class="wb-forgotten" id="wb-forgotten" href="{{ route('vendor.order.list', 'unfinished') }}" hidden></a>

    <div class="wb-board" id="wb-board" aria-busy="true">
        @foreach ($columns as $column)
            <section class="wb-column" data-column="{{ $column }}" aria-labelledby="wb-{{ $column }}">
                <h2 id="wb-{{ $column }}">{{ __("panel.board_$column") }}<span class="wb-many">0</span></h2>
                @if ($column === 'new')
                    <button type="button" class="wb-plain wb-hush" id="wb-hush" hidden>{{ VendorDesign::icon('mute') }}{{ __('panel.board_hush') }}</button>
                @endif
                <div class="wb-cards"></div>
                <p class="wb-none" hidden><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="56" height="56">{{ __("panel.board_{$column}_none") }}</p>
            </section>
        @endforeach
    </div>
    <p class="wb-keys">{{ __('panel.board_keys') }}</p>

    <dialog class="wb-side" id="wb-side" aria-label="{{ __('panel.order') }}"></dialog>
    <iframe id="wb-paper" title="{{ __('panel.print') }}" aria-hidden="true" tabindex="-1"></iframe>
@endsection

@push('scripts')
    <script type="application/json" id="wb-config">@json($boardConfig)</script>
    <script src="{{ VendorDesign::asset('board.js') }}" defer></script>
@endpush
