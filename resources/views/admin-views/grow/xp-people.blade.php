{{-- Customers and their XP, and who stands out (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\CustomerDesk;
    use App\Services\AdminPanel\OrderBoard;
    use App\Services\AdminPanel\XpDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_xp_people'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as al pe gr">
        <div class="ao-head"><h1>{{ __('admin.page_xp_people') }}</h1></div>
        <nav class="wm-chips ao-chips" aria-label="{{ __('admin.cust_which') }}">@foreach (XpDesk::SHOWS as $each)<a href="{{ route('admin.grow.xp.people', array_filter(['show' => $each === 'all' ? null : $each, 'q' => $typed])) }}" @if ($each === $show) aria-current="page" @endif>{{ __("admin.xp_show_$each") }}</a>@endforeach</nav>
        <div class="mo-filter"><form data-filter role="search">
            @if ($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
            <label class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $typed }}" maxlength="80" placeholder="{{ __('admin.cust_find') }}" aria-label="{{ __('admin.cust_find') }}"></label>
        </form></div>
        @if ($show !== 'all')<p class="wp-about">{{ __("admin.xp_show_{$show}_about") }}</p>@endif
        @if ($people->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __($typed !== '' ? 'panel.search_empty' : ($show === 'all' ? 'admin.xp_nobody' : 'admin.xp_nobody_so')) }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.find_customer') }}</th><th scope="col">{{ __('admin.cust_level') }}</th><th scope="col" class="wm-end">{{ __('admin.xp_all') }}</th>@if ($show !== 'all')<th scope="col" class="wm-end">{{ __("admin.xp_more_$show") }}</th>@endif</tr></thead>
                <tbody>@foreach ($people as $user)
                    @php $name = OrderBoard::name($user); @endphp
                    <tr>
                        <td><span class="gr-who">@include('admin-views.people._face', ['name' => $name, 'photo' => CustomerDesk::photo($user)])<span><a class="wm-a" href="{{ route('admin.people.customer', [$user->id, 'xp']) }}"><b dir="auto">{{ $name }}</b></a>@if ($user->phone)<small><bdi dir="ltr">{{ $user->phone }}</bdi></small>@endif</span></span></td>
                        <td data-label="{{ __('admin.cust_level') }}"><span>{{ (int) $user->level }}@if ($level = $levels[$user->level] ?? null) · <bdi>{{ $level->name }}</bdi>@endif</span></td>
                        <td class="wm-end" data-label="{{ __('admin.xp_all') }}"><b>{{ number_format((int) $user->total_xp) }}</b></td>
                        @if ($show !== 'all')<td class="wm-end" data-label="{{ __("admin.xp_more_$show") }}">{{ number_format((int) $user->more) }}</td>@endif
                    </tr>
                @endforeach</tbody>
            </table></section>
            @include('vendor-views.money._pages', ['list' => $people])
        @endif
    </div>
@endsection
