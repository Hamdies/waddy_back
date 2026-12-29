@php
    use App\Services\AdminPanel\XpDesk;
    use App\Services\StoreOrderBoard;
    use App\Support\OfferWords;
    $tone = ['ready' => '', 'taken' => '', 'used' => 'paid', 'over' => 'quiet', 'running' => '', 'done' => 'paid'];
@endphp
<div class="as-two pe-first">
    <div class="as-side">
        <section class="wh-card wm-list"><h2>{{ __('admin.xp_moves') }}</h2>
            @if ($moves->isEmpty())<p class="wm-none">{{ __('admin.move_none') }}</p>@else
                <table class="wm-table pe-moves">
                    <thead><tr><th scope="col">{{ __('admin.move_what') }}</th><th scope="col">{{ __('admin.col_when') }}</th><th scope="col" class="wm-end">{{ __('admin.xp_all') }}</th><th scope="col" class="wm-end">{{ __('admin.move_after') }}</th></tr></thead>
                    <tbody>@foreach ($moves as $move)
                        <tr><td><span><span>{{ XpDesk::source($move) }}</span>@if ($about = XpDesk::about($move))<small dir="auto">{{ $about }}</small>@endif @if ($giver = $by[$move->admin_id] ?? null)<small>{{ __('admin.pay_by', ['name' => $giver]) }}</small>@endif</span></td>
                            <td data-label="{{ __('admin.col_when') }}">{{ StoreOrderBoard::day($move->created_at) }}</td>
                            <td class="wm-end" data-label="{{ __('admin.xp_all') }}">@if ($move->xp_amount)<b @class(['pe-in' => $move->xp_amount > 0])><bdi dir="ltr">{{ $move->xp_amount > 0 ? '+' : '−' }} {{ number_format(abs($move->xp_amount)) }}</bdi></b>@else<span>–</span>@endif</td>
                            <td class="wm-end" data-label="{{ __('admin.move_after') }}">{{ number_format($move->balance_after) }}</td></tr>
                    @endforeach</tbody>
                </table>
                @include('vendor-views.money._pages', ['list' => $moves])
            @endif
        </section>
    </div>
    <div class="as-side">
        <section class="wh-card wh-today pe-has"><h2>{{ __('admin.xp_level', ['level' => (int) $user->level]) }}@if ($level) · <bdi>{{ $level->name }}</bdi>@endif</h2><strong>{{ __('admin.xp_many', ['count' => number_format((int) $user->total_xp)]) }}</strong>
            <small>{{ $way['is_max_level'] ? __('admin.xp_top') : __('admin.xp_to_next', ['count' => number_format($way['xp_to_next_level'])]) }}</small></section>
        <section class="wh-card"><h2>{{ __('admin.xp_give') }}</h2>
            @if (!$on)<p class="wm-none">{{ __('admin.xp_is_off') }}</p>@else
                <form class="as-stack" action="{{ route('admin.people.customer.xp', $user->id) }}" data-send novalidate>
                    @csrf<input type="hidden" name="once" value="{{ \Illuminate\Support\Str::random(20) }}">
                    <label class="wm-field"><span>{{ __('admin.xp_give_many') }}</span><input name="points" inputmode="numeric" maxlength="5" dir="ltr" autocomplete="off"></label>
                    <label class="wm-field"><span>{{ __('admin.give_reason') }}</span><input name="why" maxlength="190" dir="auto" autocomplete="off"><small>{{ __('admin.xp_give_about') }}</small></label>
                    <p class="wp-wrong" role="alert" hidden></p>
                    <button class="wp-go">{{ __('admin.xp_give') }}</button>
                </form>
            @endif
        </section>
        <section class="wh-card"><h2>{{ __('admin.xp_prizes') }}</h2>
            @if ($prizes->isEmpty())<p class="wm-none">{{ __('admin.xp_prizes_none') }}</p>@else
                <ul class="wm-slow">@foreach ($prizes as $won)@php $state = XpDesk::won($won); @endphp
                    <li><span><b dir="auto">{{ $won->prize->title }}</b><small>{{ __('admin.xp_level', ['level' => $won->prize->level?->level_number]) }} · {{ XpDesk::gives($won->prize) }}@if (in_array($state, ['ready', 'taken'], true) && $won->expires_at) · {{ __('panel.coupon_until', ['date' => OfferWords::day($won->expires_at->toDateString())]) }}@endif</small></span><span class="wm-state" data-state="{{ $tone[$state] }}">{{ __("admin.xp_won_$state") }}</span></li>
                @endforeach</ul>@endif
        </section>
        @if ($challenges->isNotEmpty())<section class="wh-card"><h2>{{ __('admin.page_xp_challenges') }}</h2>
            <ul class="wm-slow">@foreach ($challenges as $taken)@php $state = XpDesk::went($taken); @endphp
                <li><span><b dir="auto">{{ $taken->challenge->title }}</b><small>{{ __('admin.xp_many', ['count' => number_format($taken->challenge->xp_reward)]) }}@if ($taken->started_at) · {{ OfferWords::day($taken->started_at->toDateString()) }}@endif</small></span><span class="wm-state" data-state="{{ $state === 'taken' ? 'paid' : $tone[$state] }}">{{ __("admin.xp_went_$state") }}</span></li>
            @endforeach</ul></section>@endif
    </div>
</div>
