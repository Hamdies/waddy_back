@extends('layouts.admin.app')

@section('title', translate('messages.feed_title'))

@section('content')
    <div class="content container-fluid">
        <div class="page-header">
            <h1 class="page-header-title">{{ translate('messages.feed_title') }}</h1>
            <p class="text-muted mb-0">{{ translate('messages.feed_index_hint') }}</p>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <form method="post" action="{{ route('admin.item.feeds.store') }}" class="d-flex flex-wrap align-items-end __gap-12px">
                    @csrf
                    <div class="flex-grow-1">
                        <label class="input-label" for="store_id">{{ translate('messages.store') }}</label>
                        <select name="store_id" id="store_id" class="form-control" required>
                            <option value="">---</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn--primary">{{ translate('messages.feed_add_store') }}</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-borderless table-thead-bordered table-align-middle card-table">
                    <thead class="thead-light">
                        <tr>
                            <th>{{ translate('messages.store') }}</th>
                            <th>{{ translate('messages.feed_mode') }}</th>
                            <th>{{ translate('messages.feed_last_file') }}</th>
                            <th class="text-center">{{ translate('messages.feed_to_review') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($feeds as $feed)
                            <tr>
                                <td><a href="{{ route('admin.item.feeds.show', $feed->id) }}">{{ $feed->store?->name }}</a></td>
                                <td>{{ translate('messages.feed_mode_' . $feed->mode) }}</td>
                                <td>
                                    @if ($last = $lastFiles->get($feed->id))
                                        @include('admin-views.store-feed._status', ['status' => $last->status])
                                        {{ $last->created_at->diffForHumans() }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="text-center">{{ $feed->review_count }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center p-4">{{ translate('messages.no_data_found') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
