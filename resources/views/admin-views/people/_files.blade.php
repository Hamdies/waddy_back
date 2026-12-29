@include('admin-views.products._files')
@push('head')@foreach (['lists', 'people'] as $file)<link rel="stylesheet" href="{{ asset("public/assets/admin/$file/$file.css") }}?v={{ @filemtime(public_path("assets/admin/$file/$file.css")) }}">@endforeach @endpush
