<form class="wp-search wm-search" role="search">
    @foreach ($range->query() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
    {{ \App\Support\VendorDesign::icon('search') }}<input type="search" name="search" value="{{ $search }}" inputmode="numeric" placeholder="{{ __('panel.find_order') }}" aria-label="{{ __('panel.find_order') }}">
</form>
