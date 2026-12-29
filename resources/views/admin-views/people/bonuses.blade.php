{{-- What customers get extra when they top up their wallet (AD-6). --}}
@extends('layouts.admin.next')
@php
    use App\Http\Controllers\Admin\WalletDeskController;
    use App\Services\AdminPanel\StoreDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\AppClock;
    use App\Support\StoreWords;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::money(...);
    $plain = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $tone = ['live' => 'paid', 'over' => 'quiet', 'paused' => 'quiet', 'soon' => ''];
    $mine = app()->getLocale() === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
@endphp
@section('title', __('admin.page_wallet_bonus'))
@include('admin-views.people._files')
@section('content')
    <div class="mo as al pe">
        <div class="ao-head">
            <div><h1>{{ __('admin.page_wallet_bonus') }}</h1><p class="al-about">{{ __('admin.bonus_about') }}</p></div>
            <button type="button" class="wp-go as-new" data-open="pe-bonus" data-fill="{}">{{ $icon('plus') }}{{ __('admin.bonus_new') }}</button>
        </div>
        @unless ($on)<div class="ao-tip pe-gap" data-tone="warm">{{ $icon('warn') }}<p><b>{{ __('admin.bonus_closed') }}</b><span>{{ __('admin.bonus_closed_about') }}</span></p></div>@endunless
        @if ($bonuses->isEmpty())
            <p class="wb-none"><img src="{{ VendorDesign::asset('w-pale.png') }}" alt="" width="72" height="72">{{ __('admin.bonus_none') }}</p>
        @else
            <section class="wh-card wm-list"><table class="wm-table">
                <thead><tr><th scope="col">{{ __('admin.bonus_name') }}</th><th scope="col">{{ __('admin.bonus_gives') }}</th><th scope="col">{{ __('admin.bonus_days') }}</th><th scope="col">{{ __('admin.col_state') }}</th><th></th></tr></thead>
                <tbody>@foreach ($bonuses as $bonus)
                    @php
                        $titles = StoreWords::written($bonus, 'title');
                        $abouts = StoreWords::written($bonus, 'description');
                        $called = ($titles[$mine[0]] ?? '') ?: (($titles[$mine[1]] ?? '') ?: $bonus->getRawOriginal('title'));
                        $state = WalletDeskController::state($bonus);
                        $percent = $bonus->bonus_type === 'percentage';
                        $fill = ['title_en' => $titles['en'] ?? '', 'title_ar' => $titles['ar'] ?? '', 'about_en' => $abouts['en'] ?? '', 'about_ar' => $abouts['ar'] ?? '', 'kind' => $bonus->bonus_type, 'value' => $plain($bonus->bonus_amount),
                            'most' => $percent ? $plain($bonus->maximum_bonus_amount) : '', 'least' => $plain($bonus->minimum_add_amount), 'first' => $bonus->start_date?->toDateString(), 'last' => $bonus->end_date?->toDateString()];
                    @endphp
                    <tr><td><b dir="auto">{{ $called }}</b></td>
                        <td data-label="{{ __('admin.bonus_gives') }}"><span><b>{{ __('admin.bonus_plus', ['what' => $percent ? $plain($bonus->bonus_amount) . '%' : $cash($bonus->bonus_amount)]) }}</b><small>{{ __('admin.bonus_from', ['amount' => $cash($bonus->minimum_add_amount)]) }}@if ($percent) · {{ __('admin.bonus_top', ['amount' => $cash($bonus->maximum_bonus_amount)]) }}@endif</small></span></td>
                        <td data-label="{{ __('admin.bonus_days') }}">{{ __('admin.bonus_dates', ['first' => $bonus->start_date ? StoreDesk::day($bonus->start_date) : '–', 'last' => $bonus->end_date ? StoreDesk::day($bonus->end_date) : '–']) }}</td>
                        <td data-label="{{ __('admin.col_state') }}"><span class="wm-state" data-state="{{ $tone[$state] }}">{{ __("panel.offer_state_$state") }}</span></td>
                        <td><div class="wg-acts">
                            @if ($state !== 'over')@include('vendor-views.grow._switch', ['url' => route('admin.people.bonuses.turn', $bonus->id), 'on' => (bool) $bonus->status, 'label' => __('panel.item_on_of', ['name' => $called])])@endif
                            <button type="button" class="wp-link" data-open="pe-bonus" data-fill="{{ json_encode($fill) }}" data-action="{{ route('admin.people.bonuses.save', $bonus->id) }}" data-title="{{ __('admin.word_edit', ['name' => $called]) }}">{{ __('panel.edit') }}</button>
                            <form action="{{ route('admin.people.bonuses.drop', $bonus->id) }}" data-send data-ask="{{ __('admin.word_delete_ask', ['name' => $called]) }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('panel.delete') }}</button></form>
                        </div></td></tr>
                @endforeach</tbody></table>
                @include('vendor-views.money._pages', ['list' => $bonuses])
            </section>
        @endif
    </div>
    <dialog class="wd-dialog wp-dialog wg-dialog" id="pe-bonus" aria-labelledby="pe-bonus-title">
        <form action="{{ route('admin.people.bonuses.add') }}" data-send novalidate>
            @csrf
            <header><h2 id="pe-bonus-title">{{ __('admin.bonus_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ $icon('close') }}</button></header>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="191" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="191" dir="rtl" autocomplete="off"></label>
            </div>
            <fieldset class="wg-seg"><legend>{{ __('admin.bonus_kind') }}</legend>
                @foreach (['percentage' => 'percent', 'amount' => 'amount'] as $kind => $word)<label><input type="radio" name="kind" value="{{ $kind }}" @checked($kind === 'percentage')><span>{{ __("panel.offer_kind_$word") }}</span></label>@endforeach
            </fieldset>
            <div class="wg-pair">
                <label class="wm-field"><span data-for="percentage">{{ __('admin.bonus_percent') }}</span><span data-for="amount">{{ __('admin.bonus_amount') }}</span><input name="value" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('admin.bonus_least') }}</span><input name="least" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
            </div>
            <label class="wm-field" data-for="percentage"><span>{{ __('admin.bonus_most') }}</span><input name="most" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="first" value="{{ AppClock::now()->toDateString() }}"></label>
                <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="last" value="{{ AppClock::now()->addDays(29)->toDateString() }}"></label>
            </div>
            <details class="wg-more"><summary>{{ __('admin.bonus_words') }} <small>{{ __('panel.optional') }}</small></summary>
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><textarea name="about_en" rows="2" maxlength="1000" dir="ltr"></textarea></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><textarea name="about_ar" rows="2" maxlength="1000" dir="rtl"></textarea></label>
            </details>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go">{{ __('panel.save') }}</button>
        </form>
    </dialog>
@endsection
