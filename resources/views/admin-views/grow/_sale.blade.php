{{-- The window for a flash sale. Needs kinds. --}}
<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="gr-sale" aria-labelledby="gr-sale-title">
    <form action="{{ route('admin.grow.sales.add') }}" data-send novalidate>
        @csrf
        <header><h2 id="gr-sale-title">{{ __('admin.sale_new') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ \App\Support\VendorDesign::icon('close') }}</button></header>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="100" dir="ltr" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="100" dir="rtl" autocomplete="off"></label>
        </div>
        <label class="wm-field"><span>{{ __('admin.col_kind') }}</span><select name="module">@foreach ($kinds as $kind)<option value="{{ $kind->id }}">{{ \App\Services\AdminPanel\StoreDesk::kind($kind->id) }}</option>@endforeach</select></label>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('panel.offer_starts') }}</span><input type="date" name="start_date" value="{{ now()->toDateString() }}"></label>
            <label class="wm-field"><span>{{ __('admin.sale_from_time') }}</span><input type="time" name="from_time" value="10:00"></label>
            <label class="wm-field"><span>{{ __('panel.offer_ends') }}</span><input type="date" name="end_date" value="{{ now()->toDateString() }}"></label>
            <label class="wm-field"><span>{{ __('admin.sale_until_time') }}</span><input type="time" name="until_time" value="22:00"></label>
        </div>
        <label class="wm-field"><span>{{ __('admin.sale_share') }}</span><input name="share" inputmode="decimal" maxlength="5" dir="ltr" autocomplete="off" value="100"><small>{{ __('admin.sale_share_about') }}</small></label>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go">{{ __('panel.save') }}</button>
    </form>
</dialog>
