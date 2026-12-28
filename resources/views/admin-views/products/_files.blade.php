@include('admin-views.stores._files')
@push('head')
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('products.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/products/products.css') }}?v={{ @filemtime(public_path('assets/admin/products/products.css')) }}">
@endpush
