@extends('layouts.admin.app')

@section('title', translate('messages.feed_title'))

@section('content')
    @php($tz = \App\Support\AppClock::timezone())
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">{{ $feed->store->name }}</h1>
            <a href="{{ route('admin.item.feeds.index') }}">{{ translate('messages.feed_title') }}</a>
        </div>

        @if ($errors->any())
            <div class="alert alert-soft-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_upload') }}</h5></div>
            <div class="card-body">
                <form method="post" action="{{ route('admin.item.feeds.upload', $feed->id) }}" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center __gap-12px">
                    @csrf
                    <input type="file" name="file" accept=".xlsx,.csv" required aria-label="{{ translate('messages.feed_upload') }}">
                    <button type="submit" class="btn btn--primary">{{ translate('messages.feed_upload') }}</button>
                    <span class="text-muted">{{ translate('messages.feed_mode_' . $feed->mode) }}</span>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_settings') }}</h5></div>
            <div class="card-body">
                <form method="post" action="{{ route('admin.item.feeds.update', $feed->id) }}">
                    @csrf
                    <div class="row">
                        @foreach ([
                            'mode' => ['feed_mode', ['off' => 'feed_mode_off', 'test' => 'feed_mode_test', 'live' => 'feed_mode_live']],
                            'stock_type' => ['feed_stock_type', ['quantity' => 'feed_stock_quantity', 'yes_no' => 'feed_stock_yes_no']],
                            'till_timing' => ['feed_till_timing', ['packing' => 'feed_till_packing', 'pickup' => 'feed_till_pickup', 'end_of_day' => 'feed_till_end_of_day']],
                        ] as $field => [$label, $options])
                            <div class="col-md-4 form-group">
                                <label class="input-label" for="{{ $field }}">{{ translate('messages.' . $label) }}</label>
                                <select name="{{ $field }}" id="{{ $field }}" class="form-control">
                                    @foreach ($options as $value => $text)
                                        <option value="{{ $value }}" @selected(old($field, $feed->$field) === $value)>{{ translate('messages.' . $text) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                        <div class="col-md-4 form-group">
                            <label class="input-label" for="external_store_no">{{ translate('messages.feed_store_no') }}</label>
                            <input type="text" name="external_store_no" id="external_store_no" class="form-control" maxlength="50" value="{{ old('external_store_no', $feed->external_store_no) }}">
                            <small class="text-muted">{{ translate('messages.feed_store_no_hint') }}</small>
                        </div>
                        @foreach (['stock_buffer' => 'feed_buffer', 'yes_stock' => 'feed_yes_stock', 'max_price_change' => 'feed_max_change'] as $field => $label)
                            <div class="col-md-4 form-group">
                                <label class="input-label" for="{{ $field }}">{{ translate('messages.' . $label) }}</label>
                                <input type="number" min="0" name="{{ $field }}" id="{{ $field }}" class="form-control" value="{{ old($field, $feed->$field) }}" required>
                            </div>
                        @endforeach
                        <div class="col-12 form-group">
                            <label><input type="checkbox" name="is_full_list" value="1" @checked($feed->is_full_list)> {{ translate('messages.feed_full_list') }}</label>
                        </div>
                    </div>
                    <p class="text-muted">{{ translate('messages.feed_offer_note') }}</p>
                    <button type="submit" class="btn btn--primary">{{ translate('messages.save') }}</button>
                </form>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_files') }}</h5></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.file') }}</th>
                            <th>{{ translate('messages.feed_file_time') }}</th>
                            <th>{{ translate('messages.feed_result') }}</th>
                            <th class="text-center">{{ translate('messages.feed_count_changed') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($files as $file)
                            <tr>
                                <td><a href="{{ route('admin.item.feeds.file', [$feed->id, $file->id]) }}">{{ $file->original_name }}</a></td>
                                <td>{{ $file->snapshot_at?->copy()->setTimezone($tz)->format('Y-m-d H:i') }}</td>
                                <td>@include('admin-views.store-feed._status', ['status' => $file->status]) {{ $file->message }}</td>
                                <td class="text-center">{{ $file->counts['changed'] ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center p-4">{{ translate('messages.no_data_found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_to_review') }} ({{ $products->total() }})</h5></div>
            <div class="card-body pb-0"><p class="text-muted">{{ translate('messages.feed_review_hint') }}</p></div>
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered table-align-middle card-table">
                    <tbody>
                        @forelse ($products as $product)
                            <tr>
                                <td>{{ $product->name }}<br><small class="text-muted">{{ $product->barcode }}</small></td>
                                <td>{{ \App\CentralLogics\Helpers::format_currency($product->last_price) }}</td>
                                <td>
                                    <form method="post" action="{{ route('admin.item.feeds.match', [$feed->id, $product->id]) }}" class="d-flex flex-wrap __gap-12px">
                                        @csrf
                                        <select name="choice" class="form-control w-auto" aria-label="{{ translate('messages.feed_match') }}">
                                            <option value="">---</option>
                                            @foreach (['item' => ['feed_already_listed', $product->item_suggestions], 'catalog' => ['feed_from_catalogue', $product->catalog_suggestions]] as $type => [$label, $options])
                                                @if ($options->isNotEmpty())
                                                    <optgroup label="{{ translate('messages.' . $label) }}">
                                                        @foreach ($options as $option)
                                                            <option value="{{ $type }}:{{ $option['id'] }}">{{ $option['name'] }}</option>
                                                        @endforeach
                                                    </optgroup>
                                                @endif
                                            @endforeach
                                            <option value="ignore">{{ translate('messages.feed_ignore') }}</option>
                                        </select>
                                        <input type="number" name="item_id" min="1" class="form-control w-auto" placeholder="{{ translate('messages.feed_or_item_id') }}" aria-label="{{ translate('messages.feed_or_item_id') }}">
                                        <button type="submit" class="btn btn-sm btn--primary">{{ translate('messages.feed_match') }}</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td class="text-center p-4">{{ translate('messages.no_data_found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="card-footer">{!! $products->links() !!}</div>
        </div>
    </div>
@endsection
