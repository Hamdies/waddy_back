{{-- Stores, products or customers found by typing. Needs what, name, label; one for a single choice, now for what is chosen already on a page, about for a line under it. --}}
<div class="gr-pick" data-pick="{{ route('admin.grow.pick', $what) }}" data-name="{{ $name }}" @if ($one ?? false) data-one @endif @if ($now ?? []) data-now="{{ json_encode($now) }}" @endif data-none="{{ __('panel.search_empty') }}" data-away="{{ __('admin.pick_away') }}">
    <label class="wm-field"><span>{{ $label }}</span><input type="search" maxlength="80" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="gr-{{ $what }}" placeholder="{{ __("admin.pick_$what") }}"></label>
    <ul class="gr-found" id="gr-{{ $what }}" role="listbox" aria-label="{{ $label }}" hidden></ul>
    <ul class="gr-chosen"></ul>
    @if ($about ?? null)<p class="wg-small">{{ $about }}</p>@endif
</div>
