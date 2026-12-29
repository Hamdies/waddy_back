@include('admin-views.people._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/grow/grow.css') }}?v={{ @filemtime(public_path('assets/admin/grow/grow.css')) }}">@endpush
@push('scripts')<script src="{{ asset('public/assets/admin/grow/grow.js') }}?v={{ @filemtime(public_path('assets/admin/grow/grow.js')) }}" defer></script>@endpush
