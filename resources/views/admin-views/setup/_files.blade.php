@include('admin-views.grow._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/setup/setup.css') }}?v={{ @filemtime(public_path('assets/admin/setup/setup.css')) }}">@endpush
@push('scripts')<script src="{{ asset('public/assets/admin/setup/setup.js') }}?v={{ @filemtime(public_path('assets/admin/setup/setup.js')) }}" defer></script>@endpush
