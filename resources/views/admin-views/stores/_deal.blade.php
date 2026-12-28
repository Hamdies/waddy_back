@php
    use App\Http\Controllers\Admin\StoreDeskController;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\AppClock;
    $today = AppClock::now()->toDateString();
    $over = $discount && \Illuminate\Support\Str::before((string) $discount->end_date, ' ') < $today;
    $number = fn ($value) => $value > 0 ? rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') : '';
@endphp
<div class="ws-grid as-deal">
    <form class="wh-card ws-card" action="{{ route('admin.stores.commission', $store->id) }}" data-send data-edit novalidate>
        @csrf
        <div><h2>{{ __('admin.deal') }}</h2><p class="wg-small">{{ __($store->store_business_model === 'commission' ? 'admin.deal_about' : 'admin.deal_on_plan') }}</p></div>
        <label class="wm-field"><span>{{ __('admin.deal_percent') }}</span><input name="commission" value="{{ $number($store->comission) !== '' ? $number($store->comission) : ($store->comission === null ? '' : '0') }}" placeholder="{{ $number($usual) }}" inputmode="decimal" autocomplete="off" maxlength="6" dir="ltr"><small>{{ __('admin.deal_empty', ['percent' => StoreDeskController::percent($usual)]) }}</small></label>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go" disabled>{{ __('panel.save') }}</button>
        @if ($store->store_business_model !== 'commission' && AdminAccess::can('admin.business-settings.subscriptionackage.subscriberDetail'))<a class="wm-a" href="{{ route('admin.business-settings.subscriptionackage.subscriberDetail', $store->id) }}">{{ __('admin.store_link_plan') }}</a>@endif
    </form>
    <div class="wh-card ws-card as-off">
        <div class="wg-top"><div><h2>{{ __('admin.off') }}</h2><p class="wg-small">{{ __('admin.off_about') }}</p></div>@if ($discount)<span class="wm-state" data-state="{{ $over ? 'refused' : 'paid' }}">{{ __($over ? 'admin.off_over' : 'admin.off_on', ['percent' => StoreDeskController::percent($discount->discount)]) }}</span>@endif</div>
        <form action="{{ route('admin.stores.discount', $store->id) }}" data-send data-edit novalidate class="as-stack">
            @csrf
            <div class="wg-pair">
                <label class="wm-field"><span>{{ __('admin.off_percent') }}</span><input name="discount" value="{{ $number($discount?->discount) }}" placeholder="10" inputmode="decimal" autocomplete="off" maxlength="6" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.money_in', ['name' => __('admin.off_least')]) }}</span><input name="min_purchase" value="{{ $number($discount?->min_purchase) }}" placeholder="0" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('panel.money_in', ['name' => __('admin.off_most')]) }}</span><input name="max_discount" value="{{ $number($discount?->max_discount) }}" placeholder="0" inputmode="decimal" autocomplete="off" maxlength="9" dir="ltr"></label>
                <label class="wm-field"><span>{{ __('admin.off_first') }}</span><input type="date" name="from" value="{{ $discount ? \Illuminate\Support\Str::before((string) $discount->start_date, ' ') : $today }}"></label>
                <label class="wm-field"><span>{{ __('admin.off_last') }}</span><input type="date" name="until" value="{{ $discount ? \Illuminate\Support\Str::before((string) $discount->end_date, ' ') : '' }}"></label>
                <label class="wm-field"><span>{{ __('admin.off_from') }}</span><input type="time" name="start_time" value="{{ substr((string) $discount?->start_time, 0, 5) ?: '00:00' }}"></label>
                <label class="wm-field"><span>{{ __('admin.off_until') }}</span><input type="time" name="end_time" value="{{ substr((string) $discount?->end_time, 0, 5) ?: '23:59' }}"></label>
            </div>
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go" disabled>{{ __('panel.save') }}</button>
        </form>
        @if ($discount)<form action="{{ route('admin.stores.discount.gone', $store->id) }}" data-send data-ask="{{ __('admin.off_sure') }}">@csrf @method('DELETE')<button class="wp-link wp-bad">{{ __('admin.off_remove') }}</button></form>@endif
    </div>
</div>
