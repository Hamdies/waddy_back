{{-- The running orders of all stores (AD-2). orders.js asks for them every few seconds. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $config = ['data' => route('admin.orders.data'), 'panel' => route('admin.orders.panel', 'ID'), 'zones' => $zones, 'icons' => VendorDesign::asset('icons.svg'),
        'text' => ['undo' => __('admin.undo'), 'old' => __('admin.map_old'), 'help' => __('admin.needs_help'), 'offline' => __('panel.board_checking')]];
@endphp
@section('title', __('admin.orders'))
@include('admin-views.orders._files')
@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
@endpush
@section('content')
    <div class="ao-head">
        <h1>{{ __('admin.orders') }}</h1>
        @if ($kinds)<div class="ao-seg" id="ao-kinds" role="group" aria-label="{{ __('admin.kinds') }}">@foreach ($kinds as $kind)<button type="button" data-kind="{{ $kind }}" aria-pressed="{{ $kind === 'all' ? 'true' : 'false' }}">{{ __("admin.kind_$kind") }}</button>@endforeach</div>@endif
        <button type="button" class="wb-plain ao-help" id="ao-help" aria-pressed="false">{{ __('admin.needs_help') }} <b>0</b></button>
        <a class="wb-plain" id="ao-later" href="{{ route('admin.orders.open', 'later') }}" hidden></a>
        <span class="wb-live" id="ao-live" role="status" hidden><i class="wd-dot"></i><span>{{ __('panel.board_checking') }}</span></span>
    </div>
    <div class="ao-tips" id="ao-tips"></div>
    <div class="ao-seg ao-cols" id="ao-cols" role="group" aria-label="{{ __('admin.column_choose') }}">@foreach (['new', 'preparing', 'ready', 'way'] as $column)<button type="button" data-to="{{ $column }}" aria-pressed="{{ $column === 'new' ? 'true' : 'false' }}">{{ __("panel.board_$column") }} <b>0</b></button>@endforeach</div>
    <div class="ao-board" id="ao-board" data-shown="new" aria-busy="true">
        @foreach (['new', 'preparing', 'ready', 'way'] as $column)
            <section class="wb-column" data-column="{{ $column }}" aria-labelledby="ao-{{ $column }}">
                <h2 id="ao-{{ $column }}">{{ __("panel.board_$column") }}<span class="wb-many">0</span></h2>
                @if ($column === 'way')
                    <div class="ao-map-box"><div id="ao-map" role="region" aria-label="{{ __('admin.map_label') }}"></div><p id="ao-map-none" hidden>{{ __('admin.map_none') }}</p>
                        <p class="ao-legend"><span data-tone="busy">{{ __('admin.map_busy') }}</span><span data-tone="free">{{ __('admin.map_free') }}</span><span data-tone="late">{{ __('admin.map_late') }}</span></p></div>
                @endif
                <div class="wb-cards"></div>
                <p class="wb-none" hidden><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="56" height="56"><span data-none="{{ __("panel.board_{$column}_none") }}" data-help="{{ __('admin.needs_help_none') }}"></span></p>
            </section>
        @endforeach
    </div>
    <dialog class="wb-side" id="ao-side" aria-label="{{ __('panel.order') }}"></dialog>
@endsection
@push('scripts')
    <script type="application/json" id="ao-config">@json($config)</script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous" defer></script>
@endpush
