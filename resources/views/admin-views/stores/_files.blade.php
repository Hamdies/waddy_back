@include('vendor-views.store._files')
@push('head')
    @if ($map ?? false)
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous">
    @endif
    @foreach (['board', 'order'] as $file)<link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset("$file.css") }}">@endforeach
    @foreach (['orders', 'money', 'stores'] as $file)<link rel="stylesheet" href="{{ asset("public/assets/admin/$file/$file.css") }}?v={{ @filemtime(public_path("assets/admin/$file/$file.css")) }}">@endforeach
@endpush
@push('scripts')
    @if ($map ?? false)
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous" defer></script>
        <script type="application/json" id="as-config">@json(['areas' => $areas, 'zone' => ($zoned ?? true) ? route('admin.stores.zone') : null])</script>
    @endif
    <script src="{{ asset('public/assets/admin/stores/stores.js') }}?v={{ @filemtime(public_path('assets/admin/stores/stores.js')) }}" defer></script>
@endpush
