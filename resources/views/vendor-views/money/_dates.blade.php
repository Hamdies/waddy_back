{{-- Which dates. Needs $range and $choices; $keep holds what else the address carries, $file the download's route or $sheet its whole address. --}}
@php($keep = array_filter($keep ?? []))
<div class="wm-dates">
    <nav class="wm-chips" aria-label="{{ __('panel.range') }}">
        @foreach ($choices as $choice)
            <a href="{{ url()->current() . '?' . http_build_query(['period' => $choice] + $keep) }}" @if ($range->key === $choice) aria-current="true" @endif>{{ __("panel.range_$choice") }}</a>
        @endforeach
        <button type="button" data-days aria-expanded="{{ $range->key === 'custom' ? 'true' : 'false' }}" @if ($range->key === 'custom') aria-current="true" @endif>{{ $range->key === 'custom' ? $range->words() : __('panel.range_custom') }}</button>
    </nav>
    <form class="wm-days" @if ($range->key !== 'custom') hidden @endif>
        @foreach ($keep as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        @php($today = \App\Support\AppClock::now()->format('Y-m-d'))
        <label>{{ __('panel.range_from') }} <input type="date" name="from" required max="{{ $today }}" value="{{ $range->key === 'custom' ? $range->from->format('Y-m-d') : '' }}"></label>
        <label>{{ __('panel.range_to') }} <input type="date" name="to" required max="{{ $today }}" value="{{ $range->key === 'custom' ? $range->to->format('Y-m-d') : $today }}"></label>
        <button class="wp-plain">{{ __('panel.range_show') }}</button>
    </form>
    <div class="wm-files">
        @isset($sheet)
            <a class="wp-plain" href="{{ $sheet }}">{{ \App\Support\VendorDesign::icon('doc') }}{{ __('panel.download_excel') }}</a>
            <a class="wp-plain" href="{{ $sheet }}&amp;as=csv">CSV</a>
        @endisset
        @isset($file)
            <a class="wp-plain" href="{{ route($file, $range->query() + $keep) }}">{{ \App\Support\VendorDesign::icon('doc') }}{{ __('panel.download_excel') }}</a>
            <a class="wp-plain" href="{{ route($file, $range->query() + $keep + ['as' => 'csv']) }}">CSV</a>
        @endisset
    </div>
</div>
@if ($range->cut)
    <p class="wp-note">{{ __('panel.range_cut', ['days' => $range->days()]) }}</p>
@endif
