@extends('layouts.vendor.next')

@section('title', __('panel.' . $entry['key']))

@section('content')
    <h1>{{ __('panel.' . $entry['key']) }}</h1>
    <p class="wd-lead">{{ __('panel.' . $entry['key'] . '_about') }}</p>
    <ul class="wd-list">
        @foreach (array_filter($entry['pages'], fn ($page) => $page['tab']) as $page)
            <li><a href="{{ $page['url'] }}"><b>{{ __('panel.' . $page['key']) }}</b><span>{{ __('panel.' . $page['key'] . '_about') }}</span></a></li>
        @endforeach
    </ul>
@endsection
