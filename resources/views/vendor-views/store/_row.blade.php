{{-- One on/off setting. Needs switch, store, on. --}}
<div class="ws-row">
    <p><b>{{ __("panel.sw_$switch") }}</b><small>{{ __("panel.sw_{$switch}_about") }}</small></p>
    @include('vendor-views.grow._switch', ['url' => route('vendor.business-settings.switch', [$store->id, $switch]), 'label' => __("panel.sw_$switch")])
</div>
