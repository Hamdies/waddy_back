<div class="as-two">
    <form class="wh-card ws-card" action="{{ route('admin.people.rider.details', $rider->id) }}" data-send data-edit novalidate>
        @csrf
        <h2>{{ __('admin.rd_who') }}</h2>
        @include('admin-views.people._rider_form')
        @include('admin-views.people._rider_password', ['needed' => false])
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go" disabled>{{ __('panel.save') }}</button>
    </form>
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.rd_papers') }}</h2>
            @if (\App\Services\AdminPanel\RiderDesk::papers($rider))@include('admin-views.people._rider_papers')<p class="wm-none">{{ __('admin.rd_papers_about') }}</p>@else<p class="wm-none">{{ __('admin.rd_papers_none') }}</p>@endif
        </section>
        <section class="wh-card"><h2>{{ __($rider->status ? 'admin.rd_block' : 'admin.rd_unblock') }}</h2>
            <div class="ws-row"><p><small>{{ __($rider->status ? 'admin.rd_block_about' : 'admin.rd_unblock_about') }}</small></p>
                <form action="{{ route('admin.people.rider.block', $rider->id) }}" data-send @if ($rider->status) data-ask="{{ __('admin.rd_block_sure', ['name' => $name]) }}" @endif>@csrf<input type="hidden" name="on" value="{{ $rider->status ? 0 : 1 }}"><button @class(['wb-plain' => $rider->status, 'ao-red' => $rider->status, 'wp-go' => !$rider->status])>{{ __($rider->status ? 'admin.cust_block_do' : 'admin.rd_unblock') }}</button></form></div>
        </section>
        @if ($removable)
            <section class="wh-card"><h2>{{ __('admin.rd_drop') }}</h2>
                <div class="ws-row"><p><small>{{ __('admin.rd_drop_about') }}</small></p>
                    <form action="{{ route('admin.people.rider.drop', $rider->id) }}" data-send data-ask="{{ __('admin.rd_drop_sure', ['name' => $name]) }}">@csrf @method('DELETE')<button class="wb-plain ao-red">{{ __('panel.delete') }}</button></form></div>
            </section>
        @endif
    </div>
</div>
