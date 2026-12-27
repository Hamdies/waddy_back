{{-- Days the store is closed. Needs holidays. --}}
@php
    use App\Services\StoreHolidayService;
    use App\Support\AppClock;
    use App\Support\StoreWords;
    $day = AppClock::now()->toDateString();
@endphp
<section class="wh-card ws-card" id="holidays">
    <div class="wg-top"><div><h2>{{ __('panel.holidays') }}</h2><p>{{ __('panel.holidays_about') }}</p></div>
        <button type="button" class="wh-do" data-open="ws-holiday" data-fill="{{ json_encode(['from' => $day, 'until' => $day]) }}">{{ __('panel.holiday_add') }}</button></div>
    @forelse ($holidays as $holiday)
        @php($now = StoreHolidayService::day($holiday->first_day) <= $day)
        <div class="ws-row">
            <p><b>{{ StoreWords::holiday($holiday) }}</b></p>
            @if ($now)<span class="wm-state" data-state="refused">{{ __('panel.holiday_now') }}</span>@endif
            <form action="{{ route('vendor.business-settings.holiday.delete', $holiday->id) }}" data-send data-ask="{{ __($now ? 'panel.holiday_ask_now' : 'panel.holiday_ask') }}">@csrf @method('DELETE')<button class="wp-link @if (!$now) wp-bad @endif">{{ __($now ? 'panel.holiday_end' : 'panel.delete') }}</button></form>
        </div>
    @empty
        <p class="wg-small">{{ __('panel.holiday_none') }}</p>
    @endforelse
</section>
<dialog class="wd-dialog wp-dialog wg-dialog" id="ws-holiday" aria-labelledby="ws-holiday-title">
    <form action="{{ route('vendor.business-settings.holiday.add') }}" data-send novalidate>
        @csrf
        <header><h2 id="ws-holiday-title">{{ __('panel.holiday_add') }}</h2><button type="button" class="wp-x" data-close aria-label="{{ __('panel.close') }}">{{ \App\Support\VendorDesign::icon('close') }}</button></header>
        <p class="wp-about">{{ __('panel.holidays_about') }}</p>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('panel.holiday_first') }}</span><input type="date" name="from" min="{{ $day }}"></label>
            <label class="wm-field"><span>{{ __('panel.holiday_last') }}</span><input type="date" name="until" min="{{ $day }}"></label>
        </div>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go">{{ __('panel.save') }}</button>
    </form>
</dialog>
