@include('admin-views.setup._files', ['map' => true, 'zoned' => false])
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/zones/zones.css') }}?v={{ @filemtime(public_path('assets/admin/zones/zones.css')) }}">@endpush
@push('scripts')<script src="{{ asset('public/assets/admin/zones/zones.js') }}?v={{ @filemtime(public_path('assets/admin/zones/zones.js')) }}" defer></script>@endpush
