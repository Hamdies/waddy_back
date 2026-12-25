@extends('layouts.admin.app')

@section('title', $file->original_name)

@section('content')
    @php($counts = $file->counts ?? [])
    @php($report = $file->report ?? [])
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">{{ $file->original_name }}</h1>
            <a href="{{ route('admin.item.feeds.show', $feed->id) }}">{{ $feed->store->name }}</a>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <p>
                    @include('admin-views.store-feed._status', ['status' => $file->status])
                    {{ $file->status === 'queued' ? translate('messages.feed_queued_hint') : $file->message }}
                </p>
                @if ($counts)
                    <div class="row">
                        @foreach (['rows', 'matched', 'changed', 'price_held', 'now_out', 'new_listings', 'review', 'issues', 'other_branch'] as $key)
                            <div class="col-6 col-md-4 mb-2">
                                <strong>{{ number_format($counts[$key] ?? 0) }}</strong> {{ translate('messages.feed_count_' . $key) }}
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($isLatest && $file->status !== 'queued')
                    <div class="d-flex flex-wrap __gap-12px mt-2">
                        <form method="post" action="{{ route('admin.item.feeds.rerun', [$feed->id, $file->id]) }}">
                            @csrf
                            <button type="submit" class="btn btn--secondary">{{ translate('messages.feed_run_again') }}</button>
                        </form>
                        @if ($file->status === 'held' || ($counts['price_held'] ?? 0) > 0)
                            <form method="post" action="{{ route('admin.item.feeds.rerun', [$feed->id, $file->id]) }}">
                                @csrf
                                <input type="hidden" name="force" value="1">
                                <button type="submit" class="btn btn--primary">{{ translate('messages.feed_apply_held') }}</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        @if (!empty($report['held']))
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_count_price_held') }}</h5></div>
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered card-table">
                        <thead class="thead-light"><tr>
                            <th>{{ translate('messages.product') }}</th><th>{{ translate('messages.feed_before') }}</th><th>{{ translate('messages.feed_after') }}</th><th>%</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($report['held'] as $row)
                                <tr><td>{{ $row['name'] }}</td><td>{{ $row['from'] }}</td><td>{{ $row['to'] }}</td><td>{{ $row['percent'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (!empty($report['issues']) || !empty($report['problems']))
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_count_issues') }}</h5></div>
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered card-table">
                        <thead class="thead-light"><tr>
                            <th>{{ translate('messages.feed_line') }}</th><th>{{ translate('messages.barcode') }}</th><th>{{ translate('messages.product') }}</th><th>{{ translate('messages.feed_reason') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach (array_merge($report['issues'] ?? [], $report['problems'] ?? []) as $row)
                                <tr><td>{{ $row['line'] ?? '-' }}</td><td>{{ $row['barcode'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['reason'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (!empty($report['changes']))
            <div class="card">
                <div class="card-header"><h5 class="card-title">{{ translate('messages.feed_count_changed') }}</h5></div>
                @if (($counts['changed'] ?? 0) > count($report['changes']))
                    <div class="card-body pb-0 text-muted">{{ translate('messages.feed_first_rows', ['count' => count($report['changes'])]) }}</div>
                @endif
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered card-table">
                        <thead class="thead-light"><tr>
                            <th>{{ translate('messages.product') }}</th><th>{{ translate('messages.price') }}</th><th>{{ translate('messages.discount') }}</th><th>{{ translate('messages.stock') }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($report['changes'] as $row)
                                <tr>
                                    <td>{{ $row['name'] }}</td>
                                    @foreach (['price', 'discount', 'stock'] as $key)
                                        <td>
                                            @if (array_key_exists($key, $row['update']))
                                                {{ (float) $row['before'][$key] }}{{ $key === 'discount' && ($row['before']['discount_type'] ?? '') === 'percent' ? '%' : '' }}
                                                → <strong>{{ (float) $row['update'][$key] }}</strong>
                                            @else
                                                -
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection
