@include('vendor-views.grow._files')
@push('head')
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('store.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\VendorDesign::asset('store.js') }}" defer></script>
@endpush
