{{-- The store dashboard's look for a page outside its layout. The body also needs the classes "wd wd-auth". --}}
@foreach (['theme.css', ...\App\Support\VendorDesign::STYLES] as $wdFile)
    <link rel="stylesheet" href="{{ \App\Support\VendorDesign::asset($wdFile) }}">
@endforeach
