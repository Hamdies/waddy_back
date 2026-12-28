@include('admin-views.orders._files')
@push('head')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/money/money.css') }}?v={{ @filemtime(public_path('assets/admin/money/money.css')) }}">
@endpush
@push('scripts')
    <script type="application/json" id="ao-config">{"panel": "", "text": {"undo": ""}}</script>
    <script src="{{ asset('public/assets/admin/money/money.js') }}?v={{ @filemtime(public_path('assets/admin/money/money.js')) }}" defer></script>
@endpush
