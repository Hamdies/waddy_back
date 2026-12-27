@include('vendor-views.money._files')
@push('head')
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('grow.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\VendorDesign::asset('grow.js') }}" defer></script>
@endpush
