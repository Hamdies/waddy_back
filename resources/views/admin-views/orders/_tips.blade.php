{{-- What Waddy could do about more than one order (S1 to S3). --}}
@php
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
@endphp
@foreach ($tips as $tip)
    <div class="ao-tip" data-tone="{{ $tip['tone'] }}">
        {{ VendorDesign::icon($tip['tone'] === 'bad' ? 'warn' : 'tip') }}
        <p><b>{{ $tip['title'] }}</b><span>{{ $tip['about'] }}</span></p>
        <div>
            @if ($tip['key'] === 'store')
                @if ($tip['phone'])<a class="wb-plain" href="tel:{{ $tip['phone'] }}">{{ VendorDesign::icon('call') }}{{ __('panel.call') }}</a>@endif
                <button type="button" class="wb-plain" data-act="{{ route('admin.orders.pause', $tip['id']) }}" data-body="{{ json_encode(['open' => $tip['open'] ? 0 : 1]) }}">{{ __($tip['open'] ? 'admin.pause_store' : 'admin.open_store') }}</button>
            @elseif ($tip['key'] === 'zone')
                @if (AdminAccess::can('admin.users.delivery-man.list'))<a class="wb-plain" href="{{ route('admin.users.delivery-man.list') }}">{{ __('admin.tip_riders') }}</a>@endif
                @if (AdminAccess::can('admin.business-settings.zone.home'))<a class="wb-plain" href="{{ route('admin.business-settings.zone.home') }}">{{ __('admin.tip_fees') }}</a>@endif
            @else
                <a class="wb-plain" href="{{ route('admin.orders.open', 'old') }}">{{ __('admin.tip_show') }}</a>
            @endif
        </div>
    </div>
@endforeach
