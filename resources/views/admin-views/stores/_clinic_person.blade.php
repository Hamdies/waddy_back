{{-- Who asked for the clinic, and its papers if it sent some. Needs clinic. --}}
@php($chat = \App\Services\AdminPanel\ClinicDesk::chat($clinic->contact_phone))
<dl class="gr-facts">
    @if ($clinic->contact_name)<div><dt>{{ __('admin.vc_name') }}</dt><dd dir="auto">{{ $clinic->contact_name }}@if ($clinic->contact_role)<small>{{ $clinic->contact_role }}</small>@endif</dd></div>@endif
    @if ($clinic->contact_phone)<div><dt>{{ __('panel.phone') }}</dt><dd><a class="wm-a" href="tel:{{ $clinic->contact_phone }}" dir="ltr">{{ $clinic->contact_phone }}</a>@if ($chat)<small><a class="wm-a" href="{{ $chat }}" target="_blank" rel="noopener noreferrer">{{ __('admin.vc_chat') }}</a></small>@endif</dd></div>@endif
    @if ($clinic->contact_email)<div><dt>{{ __('admin.col_email') }}</dt><dd><a class="wm-a" href="mailto:{{ $clinic->contact_email }}">{{ $clinic->contact_email }}</a></dd></div>@endif
    @if ($clinic->license_number)<div><dt>{{ __('admin.vc_licence') }}</dt><dd dir="auto">{{ $clinic->license_number }}</dd></div>@endif
    @if ($clinic->license_document)<div><dt>{{ __('admin.vc_licence_paper') }}</dt><dd><a class="wm-a" href="{{ $clinic->licenseUrl() }}" target="_blank" rel="noopener noreferrer">{{ __('admin.paper_open') }}</a></dd></div>@endif
</dl>
