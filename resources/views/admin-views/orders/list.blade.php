{{-- Refunds and complaints, bank transfers, and open orders that are not on the board. A row opens at the side. --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $title = __(['refunds' => 'admin.page_refunds', 'transfers' => 'admin.page_transfers', 'later' => 'admin.page_orders_later', 'old' => 'admin.page_orders_old'][$name]);
    $here = fn (array $with) => url()->current() . (($query = http_build_query(array_filter($with + ['show' => $show, 'kind' => $kind === 'all' ? null : $kind]))) ? "?$query" : '');
    $config = ['panel' => route('admin.orders.panel', 'ID'), 'text' => ['undo' => __('admin.undo')]];
    $none = in_array($show, [null, 'waiting', 'pending'], true) ? "none_$name" : 'none_show';
@endphp
@section('title', $title)
@include('admin-views.orders._files')
@section('content')
    <div class="ao-head">
        <h1>{{ $title }}</h1>
        @if ($kinds)<nav class="ao-seg" aria-label="{{ __('admin.kinds') }}">@foreach ($kinds as $each)<a href="{{ $here(['kind' => $each === 'all' ? null : $each]) }}" @if ($each === $kind) aria-current="true" @endif>{{ __("admin.kind_$each") }}</a>@endforeach</nav>@endif
        @if (in_array($name, ['later', 'old'], true))<a class="wb-plain" href="{{ route('admin.orders.board') }}">{{ __('admin.back_board') }}</a>@endif
    </div>
    <div id="ao-list">
        @if ($chips)
            <nav class="wm-chips ao-chips" aria-label="{{ $title }}">@foreach ($chips as $chip => $count)@continue($count === false && $show !== $chip)<a href="{{ $here(['show' => $chip]) }}" @if ($chip === $show) aria-current="page" @endif>{{ __("admin.show_$chip") }}@if ($count) <b>{{ $count }}</b>@endif</a>@endforeach</nav>
        @endif
        @if ($orders->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __("admin.$none") }}</p>
        @else
            <div class="wh-table ao-table"><table>
                <thead><tr><th scope="col">{{ __('admin.col_order') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_customer') }}</th><th scope="col" class="wh-wide">{{ __('admin.col_when') }}</th><th scope="col">{{ __('admin.col_amount') }}</th><th scope="col" class="wh-wide">{{ __($show === 'waiting' ? 'admin.col_why' : 'admin.col_state') }}</th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr><td><a href="{{ route('admin.orders.show', $row['id']) }}" data-open="{{ $row['id'] }}"><span class="ao-letter" aria-hidden="true">{{ mb_strtoupper(mb_substr($row['store'], 0, 1)) }}</span><span><b dir="auto">{{ $row['store'] }}</b><small><bdi>#{{ $row['id'] }}</bdi><span class="ao-narrow"> · {{ $row['when'] }}</span></small></span></a></td>
                        <td class="wh-wide" dir="auto">{{ $row['customer'] }}</td><td class="wh-wide" title="{{ $row['day'] }}">{{ $row['when'] }}</td>
                        <td><b>{{ $row['amount'] }}</b><small class="ao-narrow">{{ $row['state'] }}</small></td><td class="wh-wide"><span class="wb-time" data-tone="{{ $row['tone'] }}">{{ $row['state'] }}</span></td></tr>
                @endforeach</tbody></table></div>
            @if ($orders->hasPages())
                <nav class="wh-pages" aria-label="{{ __('panel.pages', ['name' => $title]) }}">
                    @if ($orders->previousPageUrl())<a class="wb-plain" rel="prev" href="{{ $orders->previousPageUrl() }}">{{ __('panel.previous_page') }}</a>@endif
                    <span>{{ __('panel.page_of', ['page' => $orders->currentPage(), 'pages' => $orders->lastPage()]) }}</span>
                    @if ($orders->nextPageUrl())<a class="wb-plain" rel="next" href="{{ $orders->nextPageUrl() }}">{{ __('panel.next_page') }}</a>@endif
                </nav>
            @endif
        @endif
    </div>
    <dialog class="wb-side" id="ao-side" aria-label="{{ __('panel.order') }}"></dialog>
@endsection
@push('scripts')<script type="application/json" id="ao-config">@json($config)</script>@endpush
