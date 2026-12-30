{{-- Reasons to cancel or complain, and the ready messages of the chat (AD-8). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\SetupController;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $groups = collect(SetupController::LISTS['cancel'][3])->map(fn ($who) => ['cancel', $who, $cancel->get($who, collect())])->push(['refund', null, $refund], ['ready', null, $ready]);
@endphp
@section('title', __('admin.page_set_reasons'))
@include('admin-views.setup._files')
@section('content')
    <div class="mo as pe gr st">
        <div class="ao-head"><div><h1>{{ __('admin.page_set_reasons') }}</h1><p class="al-about">{{ __('admin.st_page_reasons') }}</p></div></div>
        <div class="gr-two">@foreach ($groups as [$list, $who, $rows])
            @php $words = 'admin.st_' . $list . ($who ? "_$who" : ''); @endphp
            <section class="wh-card" id="{{ $list . ($who ? "-$who" : '') }}"><div class="wg-top"><div><h2>{{ __($words) }}</h2><p>{{ __("{$words}_about") }}</p></div><button type="button" class="wp-plain" data-open="st-{{ $list }}" data-fill="{{ json_encode(['text_en' => '', 'text_ar' => ''] + ($who ? ['who' => $who] : [])) }}" aria-label="{{ __('admin.st_add_to', ['name' => __($words)]) }}">{{ __('admin.st_add') }}</button></div>
                @if (!$rows->contains(fn ($row) => $row->status))<p class="ao-tip st-gap">{{ __("{$words}_none") }}</p>@endif
                @if ($rows->isNotEmpty())<ul class="gr-prizes">@foreach ($rows as $row)
                    @php
                        $texts = \App\Support\StoreWords::written($row, SetupController::LISTS[$list][1]);
                        $name = $texts[app()->getLocale()] ?? '' ?: ($texts['en'] ?: $texts['ar']);
                        $fill = ['text_en' => $texts['en'], 'text_ar' => $texts['ar']] + ($who ? ['who' => $who] : []);
                    @endphp
                    <li><div><b dir="auto">{{ $name }}</b>@unless ($texts['ar'])<small>{{ __('admin.st_no_arabic') }}</small>@endunless</div>
                        <div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.setup.reasons.turn', [$list, $row->id]), 'on' => $row->status, 'label' => __('admin.camp_switch', ['name' => $name])])
                            <button type="button" class="wp-link" data-open="st-{{ $list }}" data-fill="{{ json_encode($fill) }}" data-action="{{ route('admin.setup.reasons.save', [$list, $row->id]) }}" data-title="{{ __('admin.st_edit') }}" aria-label="{{ __('admin.word_edit', ['name' => $name]) }}">{{ __('panel.edit') }}</button>
                            <form action="{{ route('admin.setup.reasons.drop', [$list, $row->id]) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad" aria-label="{{ __('admin.word_delete', ['name' => $name]) }}">{{ __('panel.delete') }}</button></form></div></li>
                @endforeach</ul>@endif
            </section>
        @endforeach</div>
    </div>
    @foreach (SetupController::LISTS as $list => [, , $most, $people])<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="st-{{ $list }}" aria-labelledby="st-{{ $list }}-title">
        <form action="{{ route('admin.setup.reasons.add', $list) }}" data-send novalidate>
            @csrf
            <header><h2 id="st-{{ $list }}-title">{{ __("admin.st_{$list}_new") }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            @if ($people)<label class="wm-field"><span>{{ __('admin.st_who') }}</span><select name="who">@foreach ($people as $who)<option value="{{ $who }}">{{ __("admin.st_who_$who") }}</option>@endforeach</select></label>@endif
            <label class="wm-field"><span>{{ __('admin.st_text_en') }}</span><input name="text_en" maxlength="{{ $most }}" dir="ltr" lang="en" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('admin.st_text_ar') }}</span><input name="text_ar" maxlength="{{ $most }}" dir="rtl" lang="ar" autocomplete="off"></label>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>@endforeach
@endsection
