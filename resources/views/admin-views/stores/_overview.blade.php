@php
    use App\Http\Controllers\Admin\StoreDeskController;
    use App\Services\StoreFind;
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Services\AdminPanel\Panel;
    $cash = StoreOrderBoard::exact(...);
    $links = array_filter([
        'products' => AdminAccess::can('admin.products.store.list') ? route('admin.products.store.list', $store->id) : null,
        'add_product' => AdminAccess::can('admin.products.store.add-new') ? route('admin.products.store.add-new', $store->id) : null,
        'orders' => Panel::allowed('orders') ? route('admin.panel.section', ['section' => 'orders', 'store' => $store->id]) : null,
        'reviews' => Panel::allowed('reviews') ? route('admin.panel.section', ['section' => 'reviews', 'store' => $store->id]) : null,
        'money' => AdminAccess::can('admin.money.reports') ? route('admin.money.reports', ['which' => 'money', 'q' => $store->name]) : null,
        'chats' => AdminAccess::can('admin.message.list') ? route('admin.message.list', ['show' => 'all', 'who' => 'store', 'q' => $store->name]) : null,
        'plan' => $store->store_business_model !== 'commission' && AdminAccess::can('admin.business-settings.subscriptionackage.subscriberDetail') ? route('admin.business-settings.subscriptionackage.subscriberDetail', $store->id) : null,
    ]);
    $percent = fn (int $part) => $numbers['orders'] ? round($part * 100 / $numbers['orders']) . '%' : '–';
@endphp
@if ($numbers['tips'])
    <div class="ao-tips">
        @foreach ($numbers['tips'] as $tip)
            <div class="ao-tip" data-tone="{{ $tip['tone'] }}">{{ $icon('warn') }}<p><b>{{ $tip['title'] }}</b><span>{{ $tip['about'] }}</span></p>@if ($tip['tab'])<div><a class="wb-plain" href="{{ route('admin.stores.show', [$store->id, $tip['tab']]) }}">{{ __('admin.paper_see') }}</a></div>@endif</div>
        @endforeach
    </div>
@endif
<div class="wm-tiles">
    <section class="wh-card wh-today"><h2>{{ __('admin.num_orders') }}</h2><strong>{{ number_format($numbers['orders']) }}</strong><small>{{ __('admin.num_orders_about', ['done' => $percent($numbers['delivered']), 'gone' => $percent($numbers['canceled'])]) }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.num_sold') }}</h2><strong>{{ $cash($numbers['sold']) }}</strong><small>{{ __('admin.num_sold_about') }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.num_balance') }}</h2><strong>{{ $cash($numbers['balance']) }}</strong><small>{{ $numbers['waiting'] > 0 ? __('admin.num_waiting', ['amount' => $cash($numbers['waiting'])]) : __('admin.num_balance_about') }}@if ($numbers['cash'] > 0) · {{ __('admin.num_cash', ['amount' => $cash($numbers['cash'])]) }}@endif</small></section>
    <section class="wh-card"><h2>{{ __('admin.col_rating') }}</h2><strong>{{ $numbers['rating'][0] ?? '–' }}</strong><small>{{ $numbers['rating'] ? trans_choice('admin.num_rating', $numbers['rating'][1], ['count' => $numbers['rating'][1]]) : __('admin.num_no_rating') }}</small></section>
    <section class="wh-card"><h2>{{ __('admin.num_products') }}</h2><strong>{{ number_format($numbers['shown']) }}</strong><small>{{ __('admin.num_products_about', ['count' => number_format($numbers['items'])]) }}@if ($numbers['asked']) · {{ __('admin.num_asked', ['count' => $numbers['asked']]) }}@endif</small></section>
</div>
<div class="as-two">
    <div class="as-side">
    <section class="wh-card"><h2>{{ __('admin.latest_orders') }}</h2>
        @if ($numbers['latest']->isEmpty())
            <p class="wm-none">{{ __('admin.no_orders_yet') }}</p>
        @else
            <ul class="wm-slow">@foreach ($numbers['latest'] as $order)
                <li><span>@if (AdminAccess::can('admin.orders.show'))<a class="wm-a" href="{{ route('admin.orders.show', $order->id) }}"><bdi>#{{ $order->id }}</bdi></a>@else<bdi>#{{ $order->id }}</bdi>@endif<small>{{ StoreOrderBoard::day($order->created_at) }} · {{ __('panel.state_' . (StoreFind::STATES[$order->order_status] ?? 'new')) }}</small></span><b class="wm-end">{{ $cash($order->order_amount) }}</b></li>
            @endforeach</ul>
        @endif
    </section>
    <section class="wh-card"><h2>{{ __('admin.notes') }}</h2><p class="wm-none">{{ __('admin.notes_about') }}</p>
        <form action="{{ route('admin.stores.note', $store->id) }}" data-send novalidate>@csrf
            <label class="wm-field"><span>{{ __('admin.note_new') }}</span><textarea name="words" rows="2" maxlength="{{ \App\Models\StoreNote::LONGEST }}" dir="auto"></textarea></label>
            <p class="ao-wrong" role="alert" hidden></p>
            <button class="wb-plain">{{ __('admin.note_add') }}</button>
        </form>
        @if ($notes->isNotEmpty())
            <ul class="wm-slow as-notes">@foreach ($notes as $note)
                <li><span><span dir="auto">{{ $note->words }}</span><small><bdi>{{ $note->by }}</bdi> · {{ StoreOrderBoard::day($note->created_at) }}</small></span>@if ($note->mine)<form action="{{ route('admin.stores.note.gone', [$store->id, $note->id]) }}" data-send data-ask="{{ __('admin.note_sure') }}">@csrf @method('DELETE')<button class="wm-a wm-end">{{ __('panel.delete') }}</button></form>@endif</li>
            @endforeach</ul>
        @endif
    </section>
    </div>
    <div class="as-side">
        <section class="wh-card"><h2>{{ __('admin.store_more') }}</h2>
            <nav class="as-links" aria-label="{{ __('admin.store_more') }}">@foreach ($links as $link => $url)<a href="{{ $url }}">{{ __("admin.store_link_$link") }}{{ $icon('down') }}</a>@endforeach</nav>
        </section>
        <section class="wh-card"><h2>{{ __('admin.store_team') }}</h2>
            @if ($team->isEmpty())
                <p class="wm-none">{{ __('admin.store_team_none') }}</p>
            @else
                <ul class="wm-slow">@foreach ($team as $one)
                    <li><span><bdi>{{ $one['name'] ?: '–' }}</bdi><small>{{ $one['role'] ?? __('panel.team_no_role') }}@if ($one['phone']) · <bdi dir="ltr">{{ $one['phone'] }}</bdi>@endif</small></span><small class="wm-end">{{ __("panel.team_is_$one[status]") }}</small></li>
                @endforeach</ul>
            @endif
            <p class="wm-none">{{ __('admin.store_team_about') }}</p>
        </section>
        <section class="wh-card"><h2>{{ __('admin.store_end') }}</h2>
            @if ($store->status)
                <div class="ws-row"><p><b>{{ __('admin.store_off') }}</b><small>{{ __('admin.store_off_about') }}</small></p><form action="{{ route('admin.stores.status', $store->id) }}" data-send data-ask="{{ __('admin.store_off_sure', ['name' => $store->name]) }}">@csrf<input type="hidden" name="on" value="0"><button class="wb-plain">{{ __('admin.store_off_do') }}</button></form></div>
            @endif
            <div class="ws-row"><p><b>{{ __('admin.store_delete') }}</b><small>{{ __($kept ? "admin.$kept" : 'admin.store_delete_about') }}</small></p>@unless ($kept)<form action="{{ route('admin.stores.delete', $store->id) }}" data-send data-ask="{{ __('admin.store_delete_sure', ['name' => $store->name]) }}">@csrf @method('DELETE')<button class="wb-plain ao-red">{{ __('panel.delete') }}</button></form>@endunless</div>
        </section>
    </div>
</div>
