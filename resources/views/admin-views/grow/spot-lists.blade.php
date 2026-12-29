{{-- The kinds of place and the areas customers choose from (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
@endphp
@section('title', __('admin.page_spots_lists'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_spots_lists') }}</h1><p class="al-about">{{ __('admin.sp_lists_about') }}</p></div></div>
        <div class="gr-two">@foreach (['kinds' => [$kinds, $inKind], 'areas' => [$areas, $inArea]] as $list => [$rows, $in])
            <section class="wh-card"><div class="wg-top"><div><h2>{{ __("admin.sp_$list") }}</h2><p>{{ __("admin.sp_{$list}_about") }}</p></div><button type="button" class="wp-plain" data-open="gr-{{ $list }}" data-fill="{}">{{ __("admin.sp_{$list}_new") }}</button></div>
                @if ($rows->isEmpty())<p class="wm-none">{{ __('admin.sp_list_none') }}</p>@else<ul class="gr-prizes">@foreach ($rows as $row)
                    @php
                        $english = $list === 'kinds' ? $row->name : ($row->display_name ?: $row->name);
                        $arabic = $list === 'kinds' ? $row->name_ar : ($row->display_name_ar ?: $row->name_ar);
                        $name = $list === 'kinds' ? $row->localized_name : $row->localized_display_name;
                        $many = (int) ($in[$row->id] ?? 0);
                        $fill = ['name_en' => $english, 'name_ar' => (string) $arabic] + ($list === 'kinds' ? ['place_in_line' => (string) $row->priority] : []);
                    @endphp
                    <li><div><b dir="auto">{{ $name }}</b><small>{{ trans_choice('admin.sp_places_in', $many, ['count' => number_format($many)]) }}@unless ($arabic) · {{ __('admin.sp_no_arabic') }}@endunless</small></div>
                        <div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.spots.lists.turn', [$list, $row->id]), 'on' => $row->is_active, 'label' => __('admin.camp_switch', ['name' => $name])])
                            <button type="button" class="wp-link" data-open="gr-{{ $list }}" data-fill="{{ json_encode($fill) }}" data-action="{{ route('admin.grow.spots.lists.save', [$list, $row->id]) }}" data-title="{{ __('admin.word_edit', ['name' => $name]) }}" aria-label="{{ __('admin.word_edit', ['name' => $name]) }}">{{ __('panel.edit') }}</button>
                            @unless ($many)<form action="{{ route('admin.grow.spots.lists.drop', [$list, $row->id]) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad" aria-label="{{ __('admin.word_delete', ['name' => $name]) }}">{{ __('panel.delete') }}</button></form>@endunless</div></li>
                @endforeach</ul>@endif
            </section>
        @endforeach</div>
    </div>
    @foreach (['kinds', 'areas'] as $list)<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-{{ $list }}" aria-labelledby="gr-{{ $list }}-title">
        <form action="{{ route('admin.grow.spots.lists.add', $list) }}" data-send novalidate>
            @csrf
            <header><h2 id="gr-{{ $list }}-title">{{ __("admin.sp_{$list}_new") }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name_en" maxlength="100" dir="ltr" lang="en" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name_ar" maxlength="100" dir="rtl" lang="ar" autocomplete="off"></label>
            </div>
            @if ($list === 'kinds')<label class="wm-field"><span>{{ __('admin.sp_line') }}</span><input name="place_in_line" inputmode="numeric" maxlength="4" dir="ltr" autocomplete="off" placeholder="0"><small>{{ __('admin.sp_line_about') }}</small></label>@endif
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>@endforeach
@endsection
