@extends('layouts.admin.next')

@section('title', __('admin.page_map'))

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/panel/live.css') }}?v={{ @filemtime(public_path('assets/admin/panel/live.css')) }}">
@endpush

@section('content')
    <div id="app"><div class="loading">…</div></div>
@endsection

@push('scripts')
    <script>
        window.LIVE = @json($boot);
    </script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
    <script src="{{ asset('public/assets/admin/panel/live.js') }}?v={{ @filemtime(public_path('assets/admin/panel/live.js')) }}"></script>
@endpush
