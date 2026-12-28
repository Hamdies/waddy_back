{{-- Money that changes hands: how much, how, and a reference. Needs $ways; $most, $amount. --}}
<label>{{ __('panel.payout_amount') }}<input name="amount" type="tel" inputmode="decimal" autocomplete="off" required maxlength="12" value="{{ $amount ?? '' }}"></label>
<label>{{ __('admin.money_way') }}<select name="method">@foreach ($ways as $way)<option value="{{ $way }}">{{ __("admin.way_$way") }}</option>@endforeach</select></label>
<label>{{ __('admin.money_ref') }}<input name="ref" maxlength="190" autocomplete="off" placeholder="{{ __('admin.money_ref_about') }}"></label>
<p class="ao-wrong" role="alert" hidden></p>
