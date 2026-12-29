@include('admin-views.people._files')
@push('head')<link rel="stylesheet" href="{{ asset('public/assets/admin/team/team.css') }}?v={{ @filemtime(public_path('assets/admin/team/team.css')) }}">@endpush
@push('scripts')<script src="{{ asset('public/assets/admin/team/team.js') }}?v={{ @filemtime(public_path('assets/admin/team/team.js')) }}" defer></script>@endpush
