@extends('layouts.vendor.app')

@section('title', translate('messages.items_bulk_import'))

@section('content')
    @php($active = $import->isActive())
    @php($failed = !$active && $import->status !== 'done')
    <div class="content container-fluid">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title">
                <span class="page-header-icon">
                    <img src="{{ asset('public/assets/admin/img/items.png') }}" class="w--22" alt="">
                </span>
                <span class="text-break" style="text-transform: none">{{ $import->original_name }}</span>
            </h1>
            <a href="{{ route('vendor.item.bulk-import') }}" class="btn btn--reset">{{ translate('messages.import_another_file') }}</a>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                @if ($active)
                    <h4 class="mb-2" id="import_title">
                        {{ translate($import->status === 'queued' ? 'messages.import_waiting' : 'messages.import_running') }}
                    </h4>
                    <div class="progress" style="height: 12px" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $import->percent() }}">
                        <div class="progress-bar bg-success" id="import_bar" style="width: {{ $import->percent() }}%"></div>
                    </div>
                    <p class="mt-2 mb-0">
                        <strong><span id="import_handled">{{ number_format($import->handled) }}</span> / <span id="import_total">{{ $import->total === null ? '…' : number_format($import->total) }}</span></strong>
                        <span class="text-muted ml-2">{{ translate('messages.import_page_can_be_closed') }}</span>
                    </p>
                @elseif ($failed)
                    <h4 class="text-danger mb-1">{{ translate('messages.import_not_finished') }}</h4>
                    <p class="mb-0">{{ translate('messages.' . ($import->message ?? 'import_stopped')) }}</p>
                @else
                    <h4 class="mb-0">{{ translate($import->skipped ? 'messages.import_done_with_problems' : 'messages.import_done') }}</h4>
                @endif

                <div class="row g-2 mt-3">
                    @foreach (array_filter([
                        'added' => $import->action === 'import' ? 'import_added' : null,
                        'updated' => $import->action === 'update' ? 'import_updated' : null,
                        'unchanged' => $import->action === 'update' ? 'import_unchanged' : null,
                        'for_approval' => $import->for_approval ? 'import_for_approval' : null,
                        'skipped' => 'import_skipped',
                    ]) as $column => $label)
                        <div class="col-6 col-md-3">
                            <div class="border rounded p-3 h-100">
                                <h3 class="mb-0 {{ $column === 'skipped' && $import->skipped ? 'text-danger' : '' }}" data-count="{{ $column }}">{{ number_format($import->$column) }}</h3>
                                <span>{{ translate("messages.$label") }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($problems->total())
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="card-title mb-0">{{ translate('messages.import_rows_to_look_at') }}
                        <span class="badge badge-soft-dark ml-1">{{ number_format($problems->total()) }}</span></h5>
                    <a href="{{ route('vendor.item.bulk-import.problems', $import->id) }}" class="btn btn--primary btn-sm">{{ translate('messages.import_download_list') }}</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-borderless table-thead-bordered table-nowrap table-align-middle card-table mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>{{ translate('messages.line') }}</th>
                                <th>{{ translate('messages.product') }}</th>
                                <th>{{ translate('messages.reason') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($problems as $problem)
                                <tr>
                                    <td>{{ $problem->line }}</td>
                                    <td class="text-wrap text-break">{{ $problem->product }}</td>
                                    <td class="text-wrap text-break">{{ \App\Http\Controllers\Vendor\ItemImportController::reason($problem) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($problems->hasPages())
                    <div class="card-footer">{!! $problems->links() !!}</div>
                @endif
            </div>
        @endif
    </div>
@endsection

@if ($active)
    @push('script_2')
        <script>
            "use strict";
            (function check() {
                setTimeout(function () {
                    $.getJSON('{{ route('vendor.item.bulk-import.status', $import->id) }}').done(function (data) {
                        if (!data.active) {
                            location.reload();
                            return;
                        }
                        $('#import_bar').css('width', data.percent + '%').parent().attr('aria-valuenow', data.percent);
                        $('#import_handled').text(data.handled.toLocaleString('en'));
                        $('#import_total').text(data.total === null ? '…' : data.total.toLocaleString('en'));
                        $('[data-count]').each(function () {
                            $(this).text(data[$(this).data('count')].toLocaleString('en'));
                        });
                        if (data.status === 'running') {
                            $('#import_title').text(@json(translate('messages.import_running')));
                        }
                        check();
                    }).fail(check);
                }, 2000);
            })();
        </script>
    @endpush
@endif
