{{-- Levels customers reach with XP, and what each one gives (AD-7). --}}
@extends('layouts.admin.next')
@php
    use App\Services\AdminPanel\PromoDesk;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\AdminPanel\XpDesk;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $some = fn ($value) => $value > 0 ? PromoDesk::number((float) $value) : '';
@endphp
@section('title', __('admin.page_xp_levels'))
@include('admin-views.grow._files')
@section('content')
    <div class="mo as pe gr">
        <div class="ao-head"><div><h1>{{ __('admin.page_xp_levels') }}</h1><p class="al-about">{{ __('admin.xp_about') }}</p></div></div>
        @unless ($on)<div class="ao-tip pe-gap">{{ $icon('warn') }}<p><b>{{ __('admin.xp_is_off') }}</b><span>{{ __('admin.xp_is_off_about') }}</span></p>@if ($may)<div><a class="wb-plain" href="{{ route('admin.grow.xp.rules') }}">{{ __('admin.page_xp_settings') }}</a></div>@endif</div>@endunless
        @unless ($may)<p class="ao-tip pe-gap">{{ __('admin.xp_zone_only') }}</p>@endunless
        @if ($levels->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.xp_no_levels') }}</p>
        @endif
        <ul class="wg-cards wg-wide gr-levels">@foreach ($levels as $level)
            @php
                [$names, $texts] = [PromoDesk::words($level, 'name'), PromoDesk::words($level, 'description')];
                $name = PromoDesk::read($names);
                $fill = ['name_en' => $names['en'], 'name_ar' => $names['ar'], 'text_en' => $texts['en'], 'text_ar' => $texts['ar'], 'starts' => (string) $level->xp_required];
            @endphp
            <li class="wh-card" id="level-{{ $level->level_number }}">
                <div class="gr-level">
                    <span class="gr-badge" aria-hidden="true">{{ $level->level_number }}@if ($level->badge_image)<img src="{{ $level->badge_image_url }}" alt="" loading="lazy" onerror="this.remove()">@endif</span>
                    <div><small>{{ __('admin.xp_level', ['level' => $level->level_number]) }}</small><h2 dir="auto">{{ $name }}</h2><p>{{ __('admin.xp_from', ['count' => number_format($level->xp_required)]) }} · {{ trans_choice('admin.xp_here', $here[$level->level_number] ?? 0, ['count' => number_format($here[$level->level_number] ?? 0)]) }}</p></div>
                    @if ($may)@include('vendor-views.grow._switch', ['url' => route('admin.grow.xp.level.turn', $level->id), 'on' => $level->status, 'label' => __('admin.xp_level_switch', ['name' => $name])])@endif
                </div>
                @unless ($level->status)<p class="wg-small">{{ __('admin.xp_level_hidden') }}</p>@endunless
                @if ($level->prizes->isEmpty())<p class="wg-small">{{ __('admin.xp_no_prize') }}</p>@else
                    <ul class="gr-prizes">@foreach ($level->prizes as $prize)
                        @php
                            $title = PromoDesk::words($prize, 'title');
                            $said = PromoDesk::read($title);
                            $badge = $prize->prize_type === 'badge';
                            $broken = XpDesk::broken($prize);
                            $has = $held[$prize->id] ?? 0;
                            $gives = ['title_en' => $title['en'], 'title_ar' => $title['ar'], 'kind' => in_array($prize->prize_type, XpDesk::PRIZES, true) ? $prize->prize_type : 'free_delivery', 'value' => $some($prize->value), 'least' => $some($prize->min_order_amount), 'valid' => (string) $prize->validity_days];
                        @endphp
                        <li>
                            <div><b dir="auto">{{ $said }}</b><small @class(['wp-bad' => $broken])>{{ XpDesk::gives($prize) }}</small>
                                @if (!$badge && !$broken)<small>{{ implode(' · ', array_filter([trans_choice('admin.xp_valid', $prize->validity_days, ['count' => $prize->validity_days]), $has ? trans_choice('admin.xp_has', $has, ['count' => number_format($has)]) : null])) }}</small>@endif</div>
                            @if ($may)<div class="wg-acts">@include('vendor-views.grow._switch', ['url' => route('admin.grow.xp.prize.turn', [$level->id, $prize->id]), 'on' => $prize->status, 'label' => __('admin.camp_switch', ['name' => $said])])
                                <button type="button" class="wp-link" data-open="gr-prize" data-fill="{{ json_encode($gives) }}" data-ticks="{{ json_encode(array_map(intval(...), (array) $prize->applicable_modules)) }}" data-action="{{ route('admin.grow.xp.prize.save', [$level->id, $prize->id]) }}" data-title="{{ __('admin.xp_prize_edit') }}" aria-label="{{ __('admin.word_edit', ['name' => $said]) }}">{{ __('panel.edit') }}</button>
                                <form action="{{ route('admin.grow.xp.prize.drop', [$level->id, $prize->id]) }}" data-send data-ask="{{ __('admin.camp_drop_ask', ['name' => $said]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad" aria-label="{{ __('admin.word_delete', ['name' => $said]) }}">{{ __('panel.delete') }}</button></form></div>@endif
                        </li>
                    @endforeach</ul>
                @endif
                @if ($may)<div class="wm-row">
                    <button type="button" class="wp-plain" data-open="gr-level" data-fill="{{ json_encode($fill) }}" data-pictures="{{ json_encode(['image' => $level->badge_image ? $level->badge_image_url : null]) }}" data-action="{{ route('admin.grow.xp.level.save', $level->id) }}" data-title="{{ __('admin.xp_level_edit', ['level' => $level->level_number]) }}">{{ __('admin.xp_level_change') }}</button>
                    <button type="button" class="wp-link" data-open="gr-prize" data-fill="{}" data-ticks="[]" data-action="{{ route('admin.grow.xp.prize.add', $level->id) }}" data-title="{{ __('admin.xp_prize_new', ['level' => $level->level_number]) }}">{{ __('admin.xp_prize_add') }}</button>
                </div>@endif
            </li>
        @endforeach</ul>
    </div>

    @if ($may)
    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-level" aria-labelledby="gr-level-title">
        <form action="" data-send novalidate>
            @csrf
            <header><h2 id="gr-level-title">{{ __('admin.xp_level_change') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="gr-badge-field">@include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('admin.xp_badge'), 'about' => __('admin.xp_badge_shape'), 'ratio' => 1, 'clear' => true])
                <label class="wm-field"><span>{{ __('admin.xp_starts') }}</span><input name="starts" inputmode="numeric" maxlength="9" dir="ltr" autocomplete="off"><small>{{ __('admin.xp_starts_about') }}</small></label></div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="name_en" maxlength="100" dir="ltr" lang="en" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="name_ar" maxlength="100" dir="rtl" lang="ar" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_en') }}</span><textarea name="text_en" rows="3" maxlength="500" dir="ltr" lang="en"></textarea></label>
                <label class="wm-field"><span>{{ __('panel.ad_text_ar') }}</span><textarea name="text_ar" rows="3" maxlength="500" dir="rtl" lang="ar"></textarea></label>
            </div>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>

    <dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-prize" aria-labelledby="gr-prize-title">
        <form action="" data-send novalidate>
            @csrf
            <header><h2 id="gr-prize-title">{{ __('admin.xp_prize_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <fieldset class="wg-seg gr-four"><legend>{{ __('admin.xp_prize_kind') }}</legend>@foreach (XpDesk::PRIZES as $kind)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($loop->first)><span>{{ __("admin.xp_prize_$kind") }}</span></label>@endforeach</fieldset>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="100" dir="ltr" lang="en" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="100" dir="rtl" lang="ar" autocomplete="off"></label>
            </div>
            <div class="wg-pair">
                <label class="wm-field" data-for="discount wallet_credit"><span>{{ __('admin.xp_value') }}</span><input name="value" inputmode="decimal" maxlength="8" dir="ltr" autocomplete="off"></label>
                <label class="wm-field" data-for="free_delivery discount"><span>{{ __('panel.offer_min') }}</span><input name="least" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off" placeholder="0"></label>
                <label class="wm-field" data-for="free_delivery discount wallet_credit"><span>{{ __('admin.xp_valid_days') }}</span><input name="valid" inputmode="numeric" maxlength="3" dir="ltr" autocomplete="off" value="30"></label>
            </div>
            <fieldset class="gr-ticks" data-for="free_delivery discount"><legend>{{ __('admin.xp_prize_where') }}</legend>@foreach ($kinds as $kind)<label class="wg-check"><input type="checkbox" name="modules[]" value="{{ $kind->id }}">{{ StoreDesk::kind($kind->id) }}</label>@endforeach</fieldset>
            <p class="wg-small" data-for="wallet_credit">{{ __('admin.xp_prize_wallet_credit_about') }}</p><p class="wg-small" data-for="discount">{{ __('admin.xp_prize_discount_about') }}</p><p class="wg-small" data-for="free_delivery">{{ __('admin.xp_prize_free_delivery_about') }}</p><p class="wg-small" data-for="badge">{{ __('admin.xp_prize_badge_about') }}</p>
            <p class="wg-small">{{ __('admin.xp_prize_who') }}</p>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
    @endif
@endsection
