{{-- What customers wrote about all riders (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $asked = array_filter(['show' => $with['show'] === 'all' ? null : $with['show'], 'rider' => $with['rider'], 'star' => $with['star'], 'q' => $with['typed']]);
@endphp
@section('title', __('admin.page_rider_reviews'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as al pe">
        <div class="ao-head"><h1>{{ __('admin.page_rider_reviews') }}</h1></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.page_rider_reviews') }}">@foreach ($count as $show => $many)<a href="{{ route('admin.people.riders.reviews', array_filter(['show' => $show === 'all' ? null : $show] + $asked)) }}" @if ($show === $with['show']) aria-current="page" @endif>{{ __("admin.rev_show_$show") }} <b>{{ number_format($many) }}</b></a>@endforeach</nav>
        <div class="mo-filter">
            <form data-filter role="search">
                @foreach (['show' => $with['show'] === 'all' ? null : $with['show'], 'rider' => $with['rider']] as $key => $value)@if ($value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $with['typed'] }}" maxlength="80" placeholder="{{ __('admin.rrev_find') }}" aria-label="{{ __('admin.rrev_find') }}"></label>
                <select name="star" aria-label="{{ __('admin.rev_stars') }}"><option value="">{{ __('admin.rev_every_star') }}</option>@foreach (range(5, 1) as $star)<option value="{{ $star }}" @selected($with['star'] === $star)>{{ str_repeat('★', $star) . str_repeat('☆', 5 - $star) }}</option>@endforeach</select>
                <a class="wb-plain mo-chip" href="{{ route('admin.people.riders.reviews.file', $asked) }}">{{ $icon('doc') }}{{ __('panel.download_excel') }}</a>
            </form>
        </div>
        @include('admin-views.people._rider_said')
    </div>
@endsection
