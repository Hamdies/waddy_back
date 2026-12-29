{{-- Who the rider is and where they ride. Needs $rider (null for a new one), $zones, $vehicles. --}}
@php
    use App\Services\AdminPanel\RiderDesk;
    $mayOrderPay = config('order.dm_freelance_enabled') || $rider?->getRawOriginal('earning');
    // Where they ride now stays in the list, also when that zone is closed.
    $places = $zones->pluck('display_name', 'id')->map(fn ($name, $id) => $name ?: $zones->firstWhere('id', $id)->name);
    if ($rider?->zone && !$places->has($rider->zone_id)) {
        $places->put($rider->zone_id, $rider->zone->display_name ?: $rider->zone->name);
    }
@endphp
<div class="wg-pair">
    <label class="wm-field"><span>{{ __('admin.first_name') }}</span><input name="f_name" value="{{ $rider?->f_name }}" maxlength="100" dir="auto" autocomplete="off"></label>
    <label class="wm-field"><span>{{ __('admin.last_name') }}</span><input name="l_name" value="{{ $rider?->l_name }}" maxlength="100" dir="auto" autocomplete="off"></label>
    <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $rider?->phone }}" maxlength="20" dir="ltr" autocomplete="off" placeholder="+20 10 0000 0000"><small>{{ __('admin.rd_phone_about') }}</small></label>
    <label class="wm-field"><span>{{ __('admin.col_email') }} <small>{{ __('panel.optional') }}</small></span><input type="email" name="email" value="{{ $rider?->email }}" maxlength="100" dir="ltr" autocomplete="off"></label>
    <label class="wm-field"><span>{{ __('admin.col_zone') }}</span><select name="zone_id">@if ($places->count() !== 1)<option value="">{{ __('admin.choose') }}</option>@endif @foreach ($places as $id => $name)<option value="{{ $id }}" @selected($rider?->zone_id === $id)>{{ $name }}</option>@endforeach</select></label>
    <label class="wm-field"><span>{{ __('admin.rd_vehicle') }}</span><select name="vehicle_id">@if ($vehicles->count() !== 1 || $rider)<option value="">{{ __('admin.choose') }}</option>@endif @foreach ($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected((int) $rider?->vehicle_id === $vehicle->id)>{{ $vehicle->type }}</option>@endforeach</select><small>{{ __('admin.rd_vehicle_about') }}</small></label>
    <label class="wm-field"><span>{{ __('admin.rd_paper') }}</span><select name="identity_type">@foreach (RiderDesk::PAPERS as $paper)<option value="{{ $paper }}" @selected($rider?->identity_type === $paper)>{{ __("admin.paper_id_$paper") }}</option>@endforeach</select></label>
    <label class="wm-field"><span>{{ __('admin.rd_number') }}</span><input name="identity_number" value="{{ $rider?->identity_number }}" maxlength="30" dir="ltr" autocomplete="off"></label>
</div>
@if ($mayOrderPay)
    <fieldset class="wg-seg"><legend>{{ __('admin.rd_pay') }}</legend>
        @foreach (['salary', 'order'] as $pay)<label><input type="radio" name="pay" value="{{ $pay }}" @checked(($rider?->earning ? 'order' : 'salary') === $pay)><span>{{ __("admin.pay_$pay") }}</span></label>@endforeach
    </fieldset>
@endif
<div class="pe-shots">
    @include('vendor-views.grow._picture', ['name' => 'image', 'label' => __('admin.rd_photo'), 'about' => __('panel.optional'), 'ratio' => '1', 'pictureNow' => $rider ? RiderDesk::photo($rider) : null])
    @foreach ([1, 2] as $n)@include('vendor-views.grow._picture', ['name' => 'papers[]', 'label' => __("admin.rd_paper_$n"), 'about' => __('panel.optional'), 'ratio' => '8 / 5', 'pictureNow' => null])@endforeach
</div>
