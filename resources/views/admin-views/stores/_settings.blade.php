<section class="wh-card ws-card as-own">
    <div><h2>{{ __('admin.own') }}</h2><p class="wg-small">{{ __('admin.own_about') }}</p></div>
    @foreach ($own as $switch)
        <div class="ws-row"><p><b>{{ __("admin.own_$switch") }}</b><small>{{ __("admin.own_{$switch}_about") }}</small></p>
            @include('vendor-views.grow._switch', ['url' => $links['switch']($switch), 'on' => (bool) $store->getRawOriginal($switch), 'label' => __("admin.own_$switch")])</div>
    @endforeach
</section>
@include('vendor-views.store._setup')
