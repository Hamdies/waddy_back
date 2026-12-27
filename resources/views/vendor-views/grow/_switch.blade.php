{{-- On or off, saved at once. Needs url, on, label. --}}
<label class="wp-switch"><input type="checkbox" role="switch" data-switch="{{ $url }}" aria-label="{{ $label }}" @checked($on)><i></i></label>
