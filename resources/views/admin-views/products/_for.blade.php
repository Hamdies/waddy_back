{{-- Above the store dashboard's product pages in the admin: whose products these are. --}}
@php($for = \App\Support\ActingStore::get())
@push('head')
    <link rel="stylesheet" href="{{ asset('public/assets/admin/products/products.css') }}?v={{ @filemtime(public_path('assets/admin/products/products.css')) }}">
@endpush
<nav class="ap-for" aria-label="{{ __('admin.items_of') }}">
    @if (\App\Support\AdminAccess::can('admin.stores.show'))<a class="ap-store" href="{{ route('admin.stores.show', $for->id) }}">@else<span class="ap-store">@endif
        <i aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($for->name), 0, 1)) }}@if ($for->getRawOriginal('logo'))<img src="{{ $for->logo_full_url }}" alt="" onerror="this.remove()">@endif</i><b dir="auto">{{ $for->name }}</b>
    @if (\App\Support\AdminAccess::can('admin.stores.show'))</a>@else</span>@endif
    @unless (request()->routeIs('admin.products.store.list'))<a href="{{ route('admin.products.store.list', $for->id) }}">{{ __('admin.items_its') }}</a>@endunless
    @if (request()->routeIs('admin.products.store.view'))<a href="{{ route('admin.products.pick', ['for' => 'copy', 'item' => request()->route('id')]) }}">{{ __('admin.items_copy') }}</a>@endif
    @unless (request()->routeIs('admin.products.store.bulk-import'))<a href="{{ route('admin.products.store.bulk-import', $for->id) }}">{{ __('admin.items_upload') }}</a>@endunless
    <a href="{{ route('admin.products.pick') }}">{{ __('admin.items_other_store') }}</a>
    <a href="{{ route('admin.products.index') }}">{{ __('admin.items_all_stores') }}</a>
</nav>
