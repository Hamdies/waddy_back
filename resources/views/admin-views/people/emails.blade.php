{{-- Email addresses left on Waddy's website for news (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_subscribers_mail'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as al pe">
        <div class="ao-head"><div><h1>{{ __('admin.page_subscribers_mail') }}@if ($many) <b class="pe-many">{{ number_format($many) }}</b>@endif</h1><p class="al-about">{{ __('admin.mail_about') }}</p></div></div>
        <div class="mo-filter"><form data-filter role="search">
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.mail_find') }}" aria-label="{{ __('admin.mail_find') }}"></label>
            <a class="wb-plain mo-chip" href="{{ route('admin.people.emails.file', array_filter(['q' => $typed])) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
        </form></div>
        @if ($rows->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : 'admin.mail_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.col_email') }}</th><th scope="col">{{ __('admin.col_joined') }}</th><th></th></tr></thead>
                <tbody>@foreach ($rows as $row)
                    <tr><td><b><bdi dir="ltr">{{ $row->email }}</bdi></b></td><td data-label="{{ __('admin.col_joined') }}">{{ $row->created_at ? StoreOrderBoard::day($row->created_at) : '–' }}</td>
                        <td><div class="wg-acts"><form action="{{ route('admin.people.emails.drop', $row->id) }}" data-send data-ask="{{ __('admin.mail_drop_ask', ['email' => $row->email]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form></div></td></tr>
                @endforeach</tbody></table>
                @include('vendor-views.money._pages', ['list' => $rows])
            </section>
        @endif
    </div>
@endsection
