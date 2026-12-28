@extends('layouts.admin.next')

@section('title', $title)

@push('head')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/panel/panel.css') }}?v={{ @filemtime(public_path('assets/admin/panel/panel.css')) }}">
@endpush

@section('content')
    <div id="app"><div class="loading">…</div></div>
@endsection

@push('scripts')
    <script>
        window.PANEL = @json($boot);
    </script>
    <script src="{{ asset('public/assets/admin/panel/panel.js') }}?v={{ @filemtime(public_path('assets/admin/panel/panel.js')) }}"></script>
@endpush
