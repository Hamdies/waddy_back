{{-- The store's products as a file, to change and upload again (RD-7). --}}
@extends(\App\Support\ActingStore::layout())

@section('title', __('panel.export'))

@include('vendor-views.store._files')

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head"><h1>{{ __('panel.export') }}</h1></div>
    <p class="wp-about">{{ __('panel.export_about') }}</p>
    <form class="wh-card ws-card" style="max-width: 640px" action="{{ \App\Support\ActingStore::route('bulk-export') }}" method="post">
        @csrf
        <fieldset class="wg-seg"><legend>{{ __('panel.export_which') }}</legend>
            @foreach (['all', 'date_wise', 'id_wise'] as $type)<label><input type="radio" name="type" value="{{ $type }}" data-type @checked($type === old('type', 'all'))><span>{{ __("panel.export_$type") }}</span></label>@endforeach
        </fieldset>
        <fieldset class="wm-fields" data-fields="date_wise" @if (old('type') !== 'date_wise') hidden disabled @endif><div class="wg-pair">
            <label class="wm-field"><span>{{ __('panel.export_from') }}</span><input type="date" name="from_date" value="{{ old('from_date') }}" required></label>
            <label class="wm-field"><span>{{ __('panel.export_to') }}</span><input type="date" name="to_date" value="{{ old('to_date') }}" required></label>
        </div></fieldset>
        <fieldset class="wm-fields" data-fields="id_wise" @if (old('type') !== 'id_wise') hidden disabled @endif><div class="wg-pair">
            <label class="wm-field"><span>{{ __('panel.export_first') }}</span><input type="number" min="1" name="start_id" value="{{ old('start_id') }}" required></label>
            <label class="wm-field"><span>{{ __('panel.export_last') }}</span><input type="number" min="1" name="end_id" value="{{ old('end_id') }}" required></label>
        </div></fieldset>
        @if ($errors->any())<p class="wp-wrong" role="alert">{{ $errors->first() }}</p>@endif
        <button class="wp-go">{{ __('panel.export_do') }}</button>
    </form>
@endsection
