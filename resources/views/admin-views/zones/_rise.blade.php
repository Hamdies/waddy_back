{{-- The window that raises the delivery fee: now for some hours, every week, or between two dates. A button with data-rise fills it. Needs kinds. --}}
@php use App\Services\AdminPanel\FeeRises; use App\Support\VendorDesign; @endphp
<dialog class="wd-dialog wp-dialog wg-dialog gr-window gr" id="zn-rise" aria-labelledby="zn-rise-title">
    <form method="post" data-send novalidate>
        @csrf
        <header><div><h2 id="zn-rise-title" data-new="{{ __('admin.zn_rise_new') }}" data-old="{{ __('admin.zn_rise_edit') }}"></h2><p class="wg-small" data-zone dir="auto"></p></div><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ VendorDesign::icon('close') }}</button></header>
        <div class="wg-pair">
            <fieldset class="wg-seg"><legend>{{ __('admin.zn_rise_by') }}</legend>@foreach (['percent', 'amount'] as $type)<label><input type="radio" name="type" value="{{ $type }}" @checked($loop->first)><span>{{ __("admin.zn_rise_by_$type") }}</span></label>@endforeach</fieldset>
            <label class="wm-field"><span>{{ __('admin.zn_rise_price') }}</span><input name="price" inputmode="decimal" maxlength="6" dir="ltr" autocomplete="off"></label>
        </div>
        <fieldset class="zn-ticks"><legend>{{ __('admin.zn_rise_for') }}</legend>@foreach ($kinds as $kind)<label class="zn-tick"><input type="checkbox" name="kinds[]" value="{{ $kind->id }}"><span><bdi>{{ $kind->module_name }}</bdi></span></label>@endforeach</fieldset>
        <fieldset class="wg-seg"><legend>{{ __('admin.zn_rise_when') }}</legend>@foreach (['now', 'weekly', 'dates'] as $when)<label data-choice="{{ $when }}"><input type="radio" name="when" value="{{ $when }}"><span>{{ __("admin.zn_rise_when_$when") }}</span></label>@endforeach</fieldset>
        <fieldset class="zn-part" data-for="now"><div class="wg-seg" role="group" aria-label="{{ __('admin.zn_rise_long') }}">@foreach (FeeRises::HOURS as $hours)<label><input type="radio" name="hours" value="{{ $hours }}" @checked($hours === 2)><span>{{ trans_choice('admin.zn_hours', $hours, ['count' => $hours]) }}</span></label>@endforeach</div><p class="wg-small">{{ __('admin.zn_rise_ends') }}</p></fieldset>
        <fieldset class="zn-part" data-for="weekly dates">
            <div class="wg-pair" data-for="dates"><label class="wm-field"><span>{{ __('admin.zn_rise_from') }}</span><input type="date" name="from"></label><label class="wm-field"><span>{{ __('admin.zn_rise_until') }}</span><input type="date" name="until"></label></div>
            <div class="zn-ticks" role="group" aria-label="{{ __('admin.zn_rise_on') }}">@foreach (FeeRises::DAYS as $day)<label class="zn-tick"><input type="checkbox" name="days[]" value="{{ $day }}"><span>{{ __('panel.day_' . strtolower($day)) }}</span></label>@endforeach</div>
            <div class="wg-pair"><label class="wm-field"><span>{{ __('admin.zn_rise_start') }}</span><input type="time" name="start"></label><label class="wm-field"><span>{{ __('admin.zn_rise_end') }}</span><input type="time" name="end"></label></div>
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.word_en') }}</span><input name="title_en" maxlength="190" dir="ltr" autocomplete="off" placeholder="Friday evening"></label>
                <label class="wm-field"><span>{{ __('admin.word_ar') }}</span><input name="title_ar" maxlength="190" dir="rtl" lang="ar" autocomplete="off" placeholder="مساء الجمعة"></label>
            </div>
        </fieldset>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('admin.zn_rise_note_en') }} <small>{{ __('panel.optional') }}</small></span><input name="note_en" maxlength="190" dir="ltr" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('admin.zn_rise_note_ar') }} <small>{{ __('panel.optional') }}</small></span><input name="note_ar" maxlength="190" dir="rtl" lang="ar" autocomplete="off"></label>
        </div>
        <p class="wg-small">{{ __('admin.zn_rise_note_about') }}</p>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go">{{ __('panel.save') }}</button>
    </form>
</dialog>
