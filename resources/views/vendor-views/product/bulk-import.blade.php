{{-- Many products from one file (RD-7). The work is in ItemImportService. --}}
@extends(\App\Support\ActingStore::layout())

@php
    use App\Support\VendorDesign;
    $icon = fn ($name) => VendorDesign::icon($name);
    $files = 'public/assets/restaurant_panel/';
    $type = $module_type;
    $symbol = \App\CentralLogics\Helpers::currency_symbol();
    $wrong = fn ($field) => new \Illuminate\Support\HtmlString('<small class="wp-wrong" data-wrong="' . $field . '" hidden></small>');
    $form = new \App\Services\StoreProductForm($store);
@endphp

@section('title', __('panel.upload'))

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush
@push('scripts')
    <script type="application/json" id="pf-start">{!! json_encode(['choices' => [], 'variants' => [], 'options' => [], 'attributes' => $attributes->map(fn ($one) => ['id' => $one->id, 'name' => $one->name])->values(), 'stock' => true, 'variantsMost' => 200, 'cellsEmpty' => __('panel.cells_empty')], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <script src="{{ VendorDesign::asset('product-form.js') }}" defer></script>
@endpush

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head"><h1>{{ __('panel.upload_title') }}</h1></div>
    <ol class="pu">
        <li class="wh-card ws-card"><h2><i>1</i>{{ __('panel.upload_get') }}</h2><p class="wg-small">{{ __('panel.upload_get_about') }}</p>
            <a class="wp-plain" href="{{ \App\Support\ActingStore::route('bulk-export-index') }}">{{ $icon('doc') }}{{ __(\App\Support\ActingStore::on() ? 'admin.items_its' : 'panel.upload_mine') }}</a>
            <a class="wp-plain" href="{{ asset($files . 'items_bulk_format_nodata.xlsx') }}" download>{{ $icon('doc') }}{{ __('panel.upload_empty') }}</a>
            <a class="wp-link" href="{{ asset($files . ($type === 'food' ? 'foods' : 'items') . '_bulk_format.xlsx') }}" download>{{ __('panel.upload_example') }}</a>
        </li>
        <li class="wh-card ws-card"><h2><i>2</i>{{ __('panel.upload_fill') }}</h2>
            <ul class="pu-rules">@foreach (['update', 'empty', 'limits'] as $rule)<li>{{ translate("messages.import_help_$rule") }}</li>@endforeach</ul>
            <a class="wm-a" href="{{ \App\Support\ActingStore::on() ? route('admin.lists.categories.index', ['kind' => $store->module_id]) : route('vendor.category.add') }}">{{ __('panel.upload_categories') }}</a>
        </li>
        <li class="wh-card ws-card"><h2><i>3</i>{{ __('panel.upload_send') }}</h2>
            <form action="{{ \App\Support\ActingStore::route('bulk-import') }}" data-send novalidate>
                @csrf
                <label class="pu-file">{{ $icon('doc') }}<b data-file-name data-first="{{ __('panel.upload_choose') }}">{{ __('panel.upload_choose') }}</b><small dir="ltr">.xlsx, .csv</small><input type="file" name="products_file" accept=".xlsx,.csv" onchange="const name=this.parentElement.querySelector('[data-file-name]');name.textContent=this.files[0]?.name??name.dataset.first"></label>
                <fieldset class="wg-seg pu-how"><legend>{{ __('panel.upload_do') }}</legend><label><input type="radio" name="button" value="update" checked><span>{{ __('panel.upload_change') }}</span></label><label><input type="radio" name="button" value="import"><span>{{ __('panel.upload_add') }}</span></label></fieldset>
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.upload_go') }}</button>
            </form>
        </li>
    </ol>

    @if ($imports->isNotEmpty())
        <section class="wh-card ws-card"><h2>{{ __('panel.upload_last') }}</h2>
            @foreach ($imports as $import)
                <div class="ws-row"><p><b><a class="wm-a" href="{{ \App\Support\ActingStore::route('bulk-import.show', $import->id) }}">{{ $import->original_name }}</a></b><small>{{ \App\CentralLogics\Helpers::time_date_format($import->created_at) }} · {{ number_format($import->added + $import->updated) }} {{ translate('messages.import_saved') }}@if ($import->unchanged) · {{ number_format($import->unchanged) }} {{ translate('messages.import_unchanged') }}@endif @if ($import->skipped) · {{ number_format($import->skipped) }} {{ translate('messages.import_skipped') }}@endif</small></p>
                    <span class="wm-state" data-state="{{ $import->isActive() ? '' : ($import->status === 'done' ? 'paid' : 'refused') }}">{{ $import->isActive() ? translate('messages.import_running') . ' ' . $import->percent() . '%' : translate($import->status === 'done' ? 'messages.import_done' : 'messages.import_not_finished') }}</span></div>
            @endforeach
        </section>
    @endif

    @if ($type === 'food' || $attributes->isNotEmpty())
        <details class="wh-card ws-card wg-more pu-cells"><summary><span><b>{{ __('panel.cells_title') }}</b><small>{{ __('panel.cells_about') }}</small></span></summary>
            <form class="pf-list" id="pf" data-cells novalidate autocomplete="off">
                @include('vendor-views.product._questions')
                <p class="wp-wrong" data-wrong="refused" role="alert" hidden></p>
                <button class="wp-go">{{ __('panel.cells_make') }}</button>
                @foreach ($type === 'food' ? ['Variations'] : ['Variations', 'ChoiceOptions', 'Attributes'] as $column)
                    <div class="wm-field" data-cell="{{ $column }}" hidden><label for="cell-{{ $column }}">{{ __('panel.cells_column', ['column' => $column]) }}</label><textarea id="cell-{{ $column }}" rows="3" readonly dir="ltr"></textarea><button type="button" class="wp-plain" data-copy-cell data-said="{{ __('panel.cells_copied') }}">{{ __('panel.cells_copy') }}</button></div>
                @endforeach
            </form>
        </details>
        @include('vendor-views.product._sizes')
    @endif
@endsection
