@php
    use App\Services\StoreOrderBoard;
    use App\Services\AdminPanel\StoreDesk;
@endphp
<div class="as-two">
    <form class="wh-card ws-card" action="{{ route('admin.people.customer.details', $user->id) }}" data-send data-edit novalidate>
        @csrf
        <h2>{{ __('admin.cust_who') }}</h2>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('admin.first_name') }}</span><input name="f_name" value="{{ $user->f_name }}" maxlength="100" dir="auto" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('admin.last_name') }}</span><input name="l_name" value="{{ $user->l_name }}" maxlength="100" dir="auto" autocomplete="off"></label>
        </div>
        <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $user->phone }}" maxlength="20" dir="ltr" autocomplete="off"><small>{{ __('admin.cust_phone_about') }}</small></label>
        <label class="wm-field"><span>{{ __('admin.col_email') }}</span><input type="email" name="email" value="{{ $user->email }}" maxlength="100" dir="ltr" autocomplete="off"></label>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go" disabled>{{ __('panel.save') }}</button>
    </form>
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.cust_about') }}</h2>
            <dl class="mo-parts">@foreach (array_filter([
                'admin.cust_language' => $user->current_language_key === 'ar' ? __('admin.lang_ar') : __('admin.lang_en'),
                'admin.cust_birthday' => $user->birth_date ? StoreDesk::day($user->birth_date) : null,
                'admin.cust_seen' => $user->last_active_at ? StoreOrderBoard::day($user->last_active_at) : null,
                'admin.cust_checked' => __($user->is_phone_verified ? 'admin.yes' : 'admin.no'),
            ]) as $label => $value)<div><dt>{{ __($label) }}</dt><dd dir="auto">{{ $value }}</dd></div>@endforeach</dl>
        </section>
        <section class="wh-card"><h2>{{ __($user->status ? 'admin.cust_block' : 'admin.cust_unblock') }}</h2>
            <div class="ws-row"><p><small>{{ __($user->status ? 'admin.cust_block_about' : 'admin.cust_unblock_about') }}</small></p>
                <form action="{{ route('admin.people.customer.block', $user->id) }}" data-send @if ($user->status) data-ask="{{ __('admin.cust_block_sure', ['name' => $name]) }}" @endif>@csrf<input type="hidden" name="on" value="{{ $user->status ? 0 : 1 }}"><button @class(['wb-plain' => $user->status, 'ao-red' => $user->status, 'wp-go' => !$user->status])>{{ __($user->status ? 'admin.cust_block_do' : 'admin.cust_unblock') }}</button></form></div>
        </section>
    </div>
</div>
