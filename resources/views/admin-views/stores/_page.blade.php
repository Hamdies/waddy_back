<div class="ws-page">
    <form class="wh-card ws-card" action="{{ route('admin.stores.page', $store->id) }}" data-send data-edit novalidate>
        @csrf
        <h2>{{ __('admin.page_what') }}</h2>
        <div class="wg-pictures ws-pictures">
            @include('vendor-views.grow._picture', ['name' => 'cover_photo', 'label' => __('panel.shop_cover'), 'about' => __('panel.shop_cover_about'), 'ratio' => '2 / 1', 'pictureNow' => $store->getRawOriginal('cover_photo') ? $store->cover_photo_full_url : null])
            @include('vendor-views.grow._picture', ['name' => 'logo', 'label' => __('panel.shop_logo'), 'about' => __('panel.shop_logo_about'), 'ratio' => '1', 'pictureNow' => $store->getRawOriginal('logo') ? $store->logo_full_url : null])
        </div>
        <div class="wg-pair">
            <label class="wm-field"><span>{{ __('panel.name_en') }}</span><input name="name_en" value="{{ $texts['name']['en'] }}" maxlength="191" dir="ltr" lang="en" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('panel.name_ar') }}</span><input name="name_ar" value="{{ $texts['name']['ar'] }}" maxlength="191" dir="rtl" lang="ar" autocomplete="off"></label>
            <label class="wm-field"><span>{{ __('panel.address_en') }}</span><textarea name="address_en" rows="2" maxlength="1000" dir="ltr" lang="en">{{ $texts['address']['en'] }}</textarea></label>
            <label class="wm-field"><span>{{ __('panel.address_ar') }}</span><textarea name="address_ar" rows="2" maxlength="1000" dir="rtl" lang="ar">{{ $texts['address']['ar'] }}</textarea></label>
            <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $store->phone }}" maxlength="20" dir="ltr" autocomplete="off"></label>
        </div>
        <p class="wp-wrong" role="alert" hidden></p>
        <button class="wp-go" disabled>{{ __('panel.save') }}</button>
    </form>
    <div class="ws-side">
        <form class="wh-card ws-card" id="place" action="{{ route('admin.stores.place', $store->id) }}" data-send data-edit novalidate>
            @csrf
            <div><h2>{{ __('admin.place') }}</h2><p class="wg-small">{{ __('admin.place_about') }}</p></div>
            @include('admin-views.stores._place', ['latitude' => $store->latitude, 'longitude' => $store->longitude])
            <p class="wp-wrong" role="alert" hidden></p>
            <button class="wp-go" disabled>{{ __('panel.save') }}</button>
        </form>
        @if ($store->vendor)
            <form class="wh-card ws-card" id="owner" action="{{ route('admin.stores.owner', $store->id) }}" data-send data-edit novalidate>
                @csrf
                <div><h2>{{ __('admin.col_owner') }}</h2><p class="wg-small">{{ __('admin.owner_about') }}</p></div>
                <div class="wg-pair">
                    <label class="wm-field"><span>{{ __('admin.first_name') }}</span><input name="f_name" value="{{ $store->vendor->f_name }}" maxlength="100" autocomplete="off" dir="auto"></label>
                    <label class="wm-field"><span>{{ __('admin.last_name') }}</span><input name="l_name" value="{{ $store->vendor->l_name }}" maxlength="100" autocomplete="off" dir="auto"></label>
                </div>
                <label class="wm-field"><span>{{ __('admin.owner_email') }}</span><input type="email" name="email" value="{{ $store->vendor->email }}" maxlength="100" dir="ltr" autocomplete="off"></label>
                <label class="wm-field"><span>{{ __('panel.phone') }}</span><input type="tel" name="phone" value="{{ $store->vendor->phone }}" maxlength="20" dir="ltr" autocomplete="off"></label>
                @include('admin-views.stores._password', ['needed' => false])
                <p class="wp-wrong" role="alert" hidden></p>
                <button class="wp-go" disabled>{{ __('panel.save') }}</button>
            </form>
        @endif
        <form class="wh-card ws-card" id="link_preview" action="{{ route('admin.stores.link', $store->id) }}" data-send data-edit novalidate>
            @csrf
            <details class="wg-more"><summary><span><b>{{ __('panel.link_preview') }}</b><small>{{ __('panel.link_preview_about') }}</small></span></summary>
                <div class="ws-fold">
                    @include('vendor-views.grow._picture', ['name' => 'meta_image', 'label' => __('panel.link_picture'), 'about' => __('panel.shop_cover_about'), 'ratio' => '2 / 1', 'pictureNow' => $store->getRawOriginal('meta_image') ? $store->meta_image_full_url : null])
                    @foreach (['en' => 'ltr', 'ar' => 'rtl'] as $language => $side)
                        <label class="wm-field"><span>{{ __("panel.link_title_$language") }}</span><input name="meta_title_{{ $language }}" value="{{ $texts['meta_title'][$language] }}" maxlength="100" dir="{{ $side }}" lang="{{ $language }}" autocomplete="off"></label>
                        <label class="wm-field"><span>{{ __("panel.link_text_$language") }}</span><textarea name="meta_description_{{ $language }}" rows="3" maxlength="1000" dir="{{ $side }}" lang="{{ $language }}">{{ strip_tags($texts['meta_description'][$language]) }}</textarea></label>
                    @endforeach
                    <p class="wp-wrong" role="alert" hidden></p>
                    <button class="wp-go" disabled>{{ __('panel.save') }}</button>
                </div>
            </details>
        </form>
    </div>
</div>
