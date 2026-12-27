{{-- Which messages the store gets, and where (RD-6). --}}
@extends('layouts.vendor.next')

@php($words = fn ($row) => \App\Support\StoreWords::notice($row))

@section('title', __('panel.notifications'))

@include('vendor-views.store._files')

@section('content')
    <div class="wp-head"><h1>{{ __('panel.notifications') }}</h1></div>
    <p class="wp-about">{{ __('panel.notice_lead') }}</p>
    <section class="wh-card ws-card">
        <table class="ws-notices">
            <thead><tr><th scope="col">{{ __('panel.notice_message') }}</th>@foreach ($channels as $channel => $column)<th scope="col">{{ __("panel.notice_$channel") }}</th>@endforeach</tr></thead>
            @foreach ($groups as $group => $rows)
                <tbody>
                    <tr><th colspan="{{ count($channels) + 1 }}" scope="rowgroup">{{ __("panel.notice_group_$group") }}</th></tr>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $words($row) }}</td>
                            @foreach ($channels as $channel => $column)
                                <td>
                                    @if ($offered[$row->key]->$column === 'active')
                                        @include('vendor-views.grow._switch', ['url' => route('vendor.business-settings.notification-status', [$row->key, $channel]), 'on' => $row->$column === 'active', 'label' => $words($row) . ', ' . __("panel.notice_$channel")])
                                    @elseif ($offered[$row->key]->$column === 'inactive')
                                        <small>{{ __('panel.notice_locked') }}</small>
                                    @else
                                        <span aria-hidden="true">–</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    </section>
@endsection
