@push('head')
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('home.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('products.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset('money.css') }}">
@endpush
@push('scripts')
    <script src="{{ \App\Support\VendorDesign::asset('money.js') }}" defer></script>
@endpush
