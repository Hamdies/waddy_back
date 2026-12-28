@push('head')
    @foreach (['home', 'products', 'money', 'board', 'order'] as $file)<link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset("$file.css") }}">@endforeach
    <link rel="stylesheet" href="{{ asset('public/assets/admin/orders/orders.css') }}?v={{ @filemtime(public_path('assets/admin/orders/orders.css')) }}">
@endpush
@push('scripts')
    <iframe id="ao-paper" title="{{ __('panel.print') }}" aria-hidden="true" tabindex="-1" hidden></iframe>
    <script src="{{ asset('public/assets/admin/orders/orders.js') }}?v={{ @filemtime(public_path('assets/admin/orders/orders.js')) }}" defer></script>
@endpush
