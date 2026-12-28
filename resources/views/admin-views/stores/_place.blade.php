{{-- Where the store is: a pin on the map, or its numbers from another map. Needs latitude and longitude. --}}
<div class="as-place" data-place data-in="{{ __('admin.place_zone', ['zone' => ':zone']) }}" data-out="{{ __('admin.place_no_zone') }}">
    <div class="as-map" role="application" aria-label="{{ __('admin.place_map') }}"></div>
    <p class="as-zone" role="status" hidden></p>
    <label class="wm-field"><span>{{ __('admin.place_numbers') }}</span><input data-at value="{{ $latitude !== null && $latitude !== '' ? "$latitude, $longitude" : '' }}" placeholder="30.0444, 31.2357" autocomplete="off" maxlength="60" dir="ltr" data-need="{{ __('admin.place_map') }}"><small>{{ __('admin.place_numbers_about') }}</small></label>
    <input type="hidden" name="latitude" value="{{ $latitude }}"><input type="hidden" name="longitude" value="{{ $longitude }}">
</div>
