<div class="as-two pe-first">
    <div class="as-side">
        <section class="wh-card wm-list"><h2>{{ __('admin.wallet_moves') }}</h2>
            @if ($money->isEmpty())<p class="wm-none">{{ __('admin.move_none') }}</p>@else @include('admin-views.people._moves', ['list' => $money, 'of' => 'money'])@endif
        </section>
        @if ($pointed)
            <section class="wh-card wm-list"><h2>{{ __('admin.points_moves') }}</h2>
                @if ($pointed->isEmpty())<p class="wm-none">{{ __('admin.move_none') }}</p>@else @include('admin-views.people._moves', ['list' => $pointed, 'of' => 'points'])@endif
            </section>
        @endif
    </div>
    <div class="as-side">
        <section class="wh-card wh-today pe-has"><h2>{{ __('admin.wallet_now') }}</h2><strong>{{ $cash($user->wallet_balance) }}</strong>@if ($pointed)<small>{{ __('admin.cust_points', ['count' => number_format((int) $user->loyalty_point)]) }}</small>@endif</section>
        <section class="wh-card"><h2>{{ __('admin.give_title') }}</h2>
            @if (!$on)
                <p class="wm-none">{{ __('admin.give_off') }}</p>
            @elseif (!$user->status)
                <p class="wm-none">{{ __('admin.give_blocked') }}</p>
            @else
                <form class="as-stack" action="{{ route('admin.people.customer.give', $user->id) }}" data-send novalidate>
                    @csrf<input type="hidden" name="once" value="{{ \Illuminate\Support\Str::random(20) }}">
                    <label class="wm-field"><span>{{ __('admin.give_amount') }}</span><input name="amount" inputmode="decimal" maxlength="9" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.give_reason') }}</span><input name="why" maxlength="190" dir="auto" autocomplete="off" list="pe-why"><datalist id="pe-why">@foreach (['late', 'missing', 'gift'] as $why)<option value="{{ __("admin.give_why_$why") }}"></option>@endforeach</datalist><small>{{ __('admin.give_reason_about') }}</small></label>
                    <p class="wp-wrong" role="alert" hidden></p>
                    <button class="wp-go">{{ __('admin.give_do') }}</button>
                </form>
            @endif
        </section>
    </div>
</div>
