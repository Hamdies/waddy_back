{{-- One on/off setting. Needs switch, on and links. --}}
<div class="ws-row">
    <p><b>{{ __("panel.sw_$switch") }}</b><small>{{ __("panel.sw_{$switch}_about") }}</small></p>
    @include('vendor-views.grow._switch', ['url' => $links['switch']($switch), 'label' => __("panel.sw_$switch")])
</div>
