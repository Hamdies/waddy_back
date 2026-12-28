{{-- Every report and tax page (AD-4): dates, filters, big numbers, bars, and the list that can be downloaded. --}}
@extends('layouts.admin.next')
@php
    use App\Services\StoreOrderBoard;
    use App\Support\AdminAccess;
    use App\Support\VendorDesign;
    $icon = VendorDesign::icon(...);
    $cash = StoreOrderBoard::money(...);
    $title = __('admin.' . ($group === 'taxes' ? "page_tax_$which" : "rep_title_$which"));
    $at = fn (array $with = []) => route("admin.money.$group", array_filter(['which' => $which] + $with + $range->query() + $keep, fn ($value) => $value !== null && $value !== ''));
    $links = ['order' => AdminAccess::can('admin.orders.show')];
    $number = fn (string $is, $value) => $is === 'money' ? $cash((float) $value) : number_format((float) $value);
    $end = fn (array $column) => in_array($column['is'], ['money', 'count', 'percent', 'rating'], true);
    $who = $who ?? null;
    $parts = $parts ?? null;
@endphp
@section('title', $title)
@include('admin-views.money._files')
@push('scripts')<script src="{{ VendorDesign::asset('money.js') }}" defer></script>@endpush
@section('content')
    <div class="mo">
        <h1 class="wm-title">{{ $title }}</h1>
        @include('vendor-views.money._dates', ['keep' => \Illuminate\Support\Arr::except($keep, 'rate'), 'sheet' => $at(['as' => 'xlsx'])])
        <div class="mo-filter">
            <form id="mo-filter">
                @foreach ($range->query() + \Illuminate\Support\Arr::only($keep, ['store', 'only']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                @foreach ($keep['rate'] ?? [] as $part => $ids)@foreach ($ids as $id)<input type="hidden" name="rate[{{ $part }}][]" value="{{ $id }}">@endforeach @endforeach
                @if (count($kinds) > 1 && $which !== 'waddy' && $who !== 'rider')<select name="kind" aria-label="{{ __('admin.rep_kind') }}"><option value="">{{ __('admin.rep_every_kind') }}</option>@foreach ($kinds as $kind)<option value="{{ $kind }}" @selected($reports->kind === $kind)>{{ __("admin.kind_$kind") }}</option>@endforeach</select>@endif
                @if ($zones->count() > 1)<select name="zone" aria-label="{{ __('admin.rep_zone') }}"><option value="">{{ __('admin.rep_every_zone') }}</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected($reports->zone === $zone->id)>{{ $zone->display_name ?: $zone->name }}</option>@endforeach</select>@endif
                @unless ($which === 'waddy')<div class="wp-search">{{ $icon('search') }}<input type="search" name="q" value="{{ $reports->typed }}" maxlength="80" placeholder="{{ $find = __('admin.rep_find_' . ($which === 'products' ? 'product' : ($who === 'rider' ? 'rider' : ($who ? 'store' : 'order')))) }}" aria-label="{{ $find }}"></div>@endunless
            </form>
            @if ($reports->store)<a class="wb-plain mo-chip" href="{{ request()->fullUrlWithQuery(['store' => null, 'page' => null]) }}" title="{{ __('admin.rep_all_stores') }}"><span dir="auto">{{ $reports->store->name }}</span>{{ $icon('close') }}</a>@endif
            @if ($who)
                <nav class="ao-seg mo-who" aria-label="{{ __('admin.pay_to') }}">@foreach (['store', 'rider'] as $each)<a href="{{ route('admin.money.reports', ['which' => 'payouts', 'only' => $each] + $range->query()) }}" @if ($each === $who) aria-current="true" @endif>{{ __("admin.pay_{$each}s") }}</a>@endforeach</nav>
            @endif
        </div>

        <div class="wm-tiles wh-first">
            @foreach ($tiles as $i => $tile)
                <section @class(['wh-card', 'wh-today' => $i === 0])><h2>{{ $tile[0] }}</h2><strong>{{ $number($tile[1], $tile[2]) }}</strong>@if ($tile[3] ?? null)<small>{{ $tile[3] }}</small>@endif</section>
            @endforeach
        </div>

        @if ($parts)
            <section class="wh-card">
                <h2>{{ __('admin.tax_parts') }}</h2>
                <form class="mo-rates" id="mo-rates">
                    @foreach ($range->query() + \Illuminate\Support\Arr::only($keep, ['zone', 'only']) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                    <table class="wm-table">
                        <thead><tr><th scope="col">{{ __('admin.tax_on') }}</th><th scope="col">{{ __('admin.tax_rate') }}</th><th scope="col" class="wm-end">{{ __('admin.tax_base') }}</th><th scope="col" class="wm-end">{{ __('panel.bill_tax') }}</th></tr></thead>
                        <tbody>@foreach ($parts as $part => $told)
                            <tr><td><b>{{ __("admin.tax_$part") }}</b><small>{{ __("admin.tax_{$part}_about") }}</small></td>
                                <td data-label="{{ __('admin.tax_rate') }}"><div class="mo-pick">@forelse ($rateChoices as $rate)<label><input type="checkbox" name="rate[{{ $part }}][]" value="{{ $rate->id }}" @checked(in_array($rate->id, $told['rates'], true))><span>{{ $rate->name }} <bdi>{{ round((float) $rate->tax_rate, 2) }}%</bdi></span></label>@empty<span>{{ __('admin.tax_no_rates') }}</span>@endforelse</div></td>
                                <td class="wm-end" data-label="{{ __('admin.tax_base') }}">{{ $cash($told['base']) }}</td>
                                <td class="wm-end" data-label="{{ __('panel.bill_tax') }}"><b>{{ $cash($told['tax']) }}</b>@if (count($told['each']) > 1)@foreach ($told['each'] as [$name, $percent, $tax])<small>{{ $name }}: {{ $cash($tax) }}</small>@endforeach @endif</td></tr>
                        @endforeach</tbody>
                    </table>
                </form>
                <p class="wh-quiet">{{ __('admin.tax_about') }}</p>
            </section>
        @endif

        @if ($bars)
            @php
                $top = max(1, collect($bars['bars'])->max('value'));
                $step = (int) ceil(count($bars['bars']) / 12);
                $best = collect($bars['bars'])->search(fn ($bar) => $bar['value'] == $top);
            @endphp
            <section class="wh-card mo-chart">
                <h2>{{ $bars['title'] }}</h2>
                <ul class="wh-bars wm-bars" @if (count($bars['bars']) > 45) data-many @endif>
                    @foreach ($bars['bars'] as $i => $bar)
                        <li data-tip="{{ $bar['words'] }}"><span class="wh-said">{{ $bar['words'] }}</span><span class="wh-pair" aria-hidden="true">@if ($i === $best)<b>{{ $number($bars['is'], $bar['value']) }}</b>@endif<i style="height:{{ round(max(0, 100 * $bar['value'] / $top), 1) }}%"></i></span><small aria-hidden="true">{{ $i % $step === 0 ? $bar['label'] : '' }}</small></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="wh-card wm-list" id="list">
            <div class="wm-over"><h2>{{ __($group === 'taxes' && $which === 'waddy' ? 'admin.tax_each' : 'admin.rep_each') }}</h2>
                @if ($chips)
                    <nav class="wm-chips" aria-label="{{ __('panel.history_filter') }}">
                        @foreach ($chips as $each => [$name, $count])
                            <a href="{{ $at(['only' => $each]) }}#list" @if ((string) $each === ($open ?? ($reports->only ?: $who ?? ''))) aria-current="true" @endif>{{ $name }}@if ($count !== null) <b>{{ number_format((float) $count) }}</b>@endif</a>
                        @endforeach
                    </nav>
                @endif
            </div>
            @if ($list->isEmpty())
                <p class="wm-none">{{ __($reports->typed !== '' ? 'panel.search_empty' : 'admin.rep_none') }}</p>
            @else
                <table class="wm-table">
                    <thead><tr>@foreach ($columns as $column)<th scope="col" @if ($end($column)) class="wm-end" @endif>{{ $column['title'] }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($list as $row)
                        <tr>@foreach ($columns as $column)<td @if ($end($column)) class="wm-end" @endif @unless ($loop->first) data-label="{{ $column['title'] }}" @endunless>@include('admin-views.money._cell')</td>@endforeach</tr>
                    @endforeach</tbody>
                </table>
                @include('vendor-views.money._pages')
            @endif
        </section>
    </div>
@endsection
