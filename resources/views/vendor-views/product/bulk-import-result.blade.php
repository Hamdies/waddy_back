{{-- One uploaded file: how far it is, and the rows that could not be saved (RD-7). --}}
@extends(\App\Support\ActingStore::layout())

@php
    use App\Support\VendorDesign;
    $active = $import->isActive();
    $failed = !$active && $import->status !== 'done';
    $counts = array_filter(['added' => $import->action === 'import' ? 'import_added' : null, 'updated' => $import->action === 'update' ? 'import_updated' : null, 'unchanged' => $import->action === 'update' ? 'import_unchanged' : null,
        'for_approval' => $import->for_approval ? 'import_for_approval' : null, 'skipped' => 'import_skipped']);
@endphp

@section('title', $import->original_name)

@include('vendor-views.store._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
@endpush

@section('content')
    @includeWhen(\App\Support\ActingStore::on(), 'admin-views.products._for')
    <div class="wp-head"><h1><bdi>{{ $import->original_name }}</bdi></h1><a class="wp-plain" href="{{ \App\Support\ActingStore::route('bulk-import') }}">{{ translate('messages.import_another_file') }}</a></div>
    <section class="wh-card ws-card">
        @if ($active)
            <h2 data-title data-running="{{ translate('messages.import_running') }}">{{ translate($import->status === 'queued' ? 'messages.import_waiting' : 'messages.import_running') }}</h2>
            <span class="wg-bar pu-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $import->percent() }}"><i style="inline-size: {{ $import->percent() }}%"></i></span>
            <p class="wg-small"><b data-handled>{{ number_format($import->handled) }}</b> / <b data-total>{{ $import->total === null ? '…' : number_format($import->total) }}</b> · {{ translate('messages.import_page_can_be_closed') }}</p>
        @elseif ($failed)
            <h2 class="wp-bad">{{ translate('messages.import_not_finished') }}</h2><p class="wg-small">{{ translate('messages.' . ($import->message ?? 'import_stopped')) }}</p>
        @else
            <h2>{{ translate($import->skipped ? 'messages.import_done_with_problems' : 'messages.import_done') }}</h2>
        @endif
        <dl class="wg-numbers pu-numbers">@foreach ($counts as $column => $label)<div><dd @class(['wp-bad' => $column === 'skipped' && $import->skipped]) data-count="{{ $column }}">{{ number_format($import->$column) }}</dd><dt>{{ translate("messages.$label") }}</dt></div>@endforeach</dl>
    </section>
    @if ($problems->total())
        <section class="wh-card ws-card">
            <div class="wg-top"><h2>{{ translate('messages.import_rows_to_look_at') }} ({{ number_format($problems->total()) }})</h2><a class="wh-do" href="{{ \App\Support\ActingStore::route('bulk-import.problems', $import->id) }}">{{ translate('messages.import_download_list') }}</a></div>
            <table class="wm-table"><thead><tr><th>{{ translate('messages.line') }}</th><th>{{ translate('messages.product') }}</th><th>{{ translate('messages.reason') }}</th></tr></thead>
                <tbody>@foreach ($problems as $problem)<tr><td data-label="{{ translate('messages.line') }}">{{ $problem->line }}</td><td data-label="{{ translate('messages.product') }}"><span dir="auto">{{ $problem->product }}</span></td><td data-label="{{ translate('messages.reason') }}"><span>{{ \App\Http\Controllers\Vendor\ItemImportController::reason($problem) }}</span></td></tr>@endforeach</tbody></table>
            @include('vendor-views.money._pages', ['list' => $problems])
        </section>
    @endif
@endsection

@if ($active)
    @push('scripts')
        <script>
            (() => {
                const $ = (part) => document.querySelector(`[${part}]`);
                const number = (value) => value.toLocaleString('en');
                const check = async () => {
                    try {
                        const answer = await fetch(@json(\App\Support\ActingStore::route('bulk-import.status', $import->id)), { headers: { Accept: 'application/json' } });
                        const now = await answer.json();
                        if (!now.active) return location.reload();
                        $('role=progressbar').setAttribute('aria-valuenow', now.percent);
                        $('role=progressbar').firstElementChild.style.inlineSize = `${now.percent}%`;
                        $('data-handled').textContent = number(now.handled);
                        $('data-total').textContent = now.total === null ? '…' : number(now.total);
                        for (const count of document.querySelectorAll('[data-count]')) count.textContent = number(now[count.dataset.count]);
                        if (now.status === 'running') $('data-title').textContent = $('data-title').dataset.running;
                    } catch { /* asked again below */ }
                    setTimeout(check, 2000);
                };
                setTimeout(check, 2000);
            })();
        </script>
    @endpush
@endif
