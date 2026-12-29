{{-- The customer behind a vote, review, voucher or sent-in place. Needs $user, which may be gone; $small is a line under the name. --}}
@php
    $name = $user ? \App\Services\AdminPanel\OrderBoard::name($user) : __('admin.sp_who_gone');
    $under = $small ?? $user?->phone;
@endphp
<span class="gr-who">@include('admin-views.people._face', ['name' => $name, 'photo' => $user ? \App\Services\AdminPanel\CustomerDesk::photo($user) : null])<span>@if ($user && \App\Support\AdminAccess::can('admin.people.customer'))<a class="wm-a" href="{{ route('admin.people.customer', $user->id) }}"><b dir="auto">{{ $name }}</b></a>@else<b dir="auto">{{ $name }}</b>@endif @if ($under)<small><bdi>{{ $under }}</bdi></small>@endif</span></span>
