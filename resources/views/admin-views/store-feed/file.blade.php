{{-- What one price and stock file did, or would do (AD-5). Looks again by itself while the file waits. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $counts = $file->counts ?? [];
    $report = $file->report ?? [];
    $say = fn (string $text, array $with = []) => translate("messages.feed_$text", $with);
    $waits = $file->status === 'queued';
    $issues = array_merge($report['issues'] ?? [], $report['problems'] ?? []);
@endphp
@section('title', $file->original_name)
@include('admin-views.products._files')
@push('head')
    <link rel="stylesheet" href="{{ VendorDesign::asset('product-form.css') }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/lists/lists.css') }}?v={{ @filemtime(public_path('assets/admin/lists/lists.css')) }}">
@endpush
@section('content')
    <div class="mo as al">
        <div class="ao-head"><div><h1><bdi>{{ $file->original_name }}</bdi></h1><p class="al-about"><a href="{{ route('admin.item.feeds.show', $feed->id) }}"><bdi>{{ $feed->store->name }}</bdi></a></p></div></div>
        <section class="wh-card ws-card">
            <div class="wg-top"><h2>{{ $say('result') }}</h2>@include('admin-views.store-feed._status', ['status' => $file->status])</div>
            @if ($waits || $file->message)<p class="wg-small">{{ $waits ? __('admin.feed_waits') : $file->message }}</p>@endif
            @if ($counts)<dl class="wg-numbers pu-numbers">@foreach (['rows', 'matched', 'changed', 'price_held', 'now_out', 'new_listings', 'review', 'issues', 'other_branch'] as $key)<div><dd>{{ number_format($counts[$key] ?? 0) }}</dd><dt>{{ $say("count_$key") }}</dt></div>@endforeach</dl>@endif
            @if ($isLatest && !$waits)
                <div class="al-acts">
                    @if ($file->status === 'held' || ($counts['price_held'] ?? 0) > 0)<form action="{{ route('admin.item.feeds.rerun', [$feed->id, $file->id]) }}" data-send data-ask="{{ __('admin.feed_accept_ask') }}">@csrf<input type="hidden" name="force" value="1"><button class="wp-go">{{ $say('apply_held') }}</button></form>@endif
                    <form action="{{ route('admin.item.feeds.rerun', [$feed->id, $file->id]) }}" data-send>@csrf<button class="wp-plain">{{ $say('run_again') }}</button></form>
                </div>
            @endif
        </section>
        @if (!empty($report['held']))
            <section class="wh-card ws-card al-gap"><h2>{{ $say('count_price_held') }}</h2><table class="wm-table"><thead><tr><th>{{ __('panel.col_product') }}</th><th>{{ $say('before') }}</th><th>{{ $say('after') }}</th><th>%</th></tr></thead>
                <tbody>@foreach ($report['held'] as $row)<tr><td><bdi>{{ $row['name'] }}</bdi></td><td data-label="{{ $say('before') }}">{{ $row['from'] }}</td><td data-label="{{ $say('after') }}">{{ $row['to'] }}</td><td data-label="%">{{ $row['percent'] }}</td></tr>@endforeach</tbody></table></section>
        @endif
        @if ($issues)
            <section class="wh-card ws-card al-gap"><h2>{{ $say('count_issues') }}</h2><table class="wm-table"><thead><tr><th>{{ __('panel.col_product') }}</th><th>{{ $say('line') }}</th><th>{{ __('panel.add_barcode') }}</th><th>{{ $say('reason') }}</th></tr></thead>
                <tbody>@foreach ($issues as $row)<tr><td><bdi>{{ $row['name'] ?: '-' }}</bdi></td><td data-label="{{ $say('line') }}">{{ $row['line'] ?? '-' }}</td><td data-label="{{ __('panel.add_barcode') }}">{{ $row['barcode'] }}</td><td data-label="{{ $say('reason') }}">{{ $row['reason'] }}</td></tr>@endforeach</tbody></table></section>
        @endif
        @if (!empty($report['changes']))
            <section class="wh-card ws-card al-gap"><h2>{{ $say('count_changed') }}</h2>
                @if (($counts['changed'] ?? 0) > count($report['changes']))<p class="wg-small">{{ $say('first_rows', ['count' => count($report['changes'])]) }}</p>@endif
                <table class="wm-table"><thead><tr><th>{{ __('panel.col_product') }}</th><th>{{ translate('messages.price') }}</th><th>{{ __('panel.form_discount') }}</th><th>{{ __('panel.add_stock') }}</th></tr></thead>
                    <tbody>@foreach ($report['changes'] as $row)<tr><td><bdi>{{ $row['name'] }}</bdi></td>
                        @foreach (['price' => 'messages.price', 'discount' => 'panel.form_discount', 'stock' => 'panel.add_stock'] as $key => $label)<td data-label="{{ translate($label) }}">@if (array_key_exists($key, $row['update']))<span dir="ltr">{{ (float) $row['before'][$key] }}{{ $key === 'discount' && ($row['before']['discount_type'] ?? '') === 'percent' ? '%' : '' }} → <b>{{ (float) $row['update'][$key] }}{{ $key === 'discount' && ($row['update']['discount_type'] ?? $row['before']['discount_type'] ?? '') === 'percent' ? '%' : '' }}</b></span>@else - @endif</td>@endforeach</tr>@endforeach</tbody></table></section>
        @endif
    </div>
@endsection
@if ($waits)
    @push('scripts')<script>setInterval(() => { if (!document.hidden) location.reload(); }, 5000);</script>@endpush
@endif
