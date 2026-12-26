@extends('layouts.vendor.app')

@section('title',translate('messages.dashboard'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    <div class="content container-fluid">


         @if(\App\CentralLogics\Helpers::employee_module_permission_check('dashboard'))
        <div class="wd-home">
            <div class="wd-row">
                <h1>{{ __('panel.home') }}</h1>
                <div class="wd-segments" role="group" aria-label="{{ __('panel.period') }}">
                    @foreach (['today', 'this_month', 'overall'] as $period)
                        <button type="button" data-period="{{ $period }}" aria-pressed="{{ $params['statistics_type'] === $period ? 'true' : 'false' }}">{{ __("panel.period_$period") }}</button>
                    @endforeach
                </div>
            </div>

            @if ($out_of_stock_count)
                <div class="wd-note" id="wd-low" hidden>
                    @if ($item)
                        <img class="onerror-image" src="{{ $item->image_full_url }}" data-onerror-image="{{ asset('public/assets/admin/img/160x160/img2.jpg') }}" alt="">
                    @else
                        {{ \App\Support\VendorDesign::icon('warn') }}
                    @endif
                    <span>{{ $item ? __('panel.low_stock_one', ['name' => $item->name]) : __('panel.low_stock_many', ['count' => number_format($out_of_stock_count)]) }}</span>
                    <a href="{{ route('vendor.item.stock-limit-list') }}">{{ __('panel.low_stock_show') }}</a>
                    <button type="button">{{ __('panel.later') }}</button>
                </div>
            @endif

            <div class="wd-tiles" id="order_stats">
                @include('vendor-views.partials._dashboard-order-stats', ['data' => $data])
            </div>

            <div class="wd-card">
                @php($amount = array_sum($earning))
                <div class="wd-row">
                    <h2>{{ __('panel.this_year') }}</h2>
                    <div class="wd-legend">
                        <span><i></i>{{ __('panel.earned') }} <b>{{ \App\CentralLogics\Helpers::format_currency($amount) }}</b></span>
                        <span><i></i>{{ __('panel.commission') }} <b>{{ \App\CentralLogics\Helpers::format_currency(array_sum($commission)) }}</b></span>
                    </div>
                </div>
                <div class="wd-chart">
                            <canvas id="updatingData" class="h-100"
                                    data-hs-chartjs-options='{
                            "type": "bar",
                            "data": {
                              "labels": {!! json_encode(collect(range(1, 12))->map(fn ($m) => \Carbon\Carbon::create(2026, $m)->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'ar' ? 'MMMM' : 'MMM')), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) !!},
                              "datasets": [{
                                "data": [{{$earning[1]}},{{$earning[2]}},{{$earning[3]}},{{$earning[4]}},{{$earning[5]}},{{$earning[6]}},{{$earning[7]}},{{$earning[8]}},{{$earning[9]}},{{$earning[10]}},{{$earning[11]}},{{$earning[12]}}],
                                "backgroundColor": "#134E4A",
                                "hoverBackgroundColor": "#134E4A",
                                "borderColor": "#134E4A"
                              },
                              {
                                "data": [{{$commission[1]}},{{$commission[2]}},{{$commission[3]}},{{$commission[4]}},{{$commission[5]}},{{$commission[6]}},{{$commission[7]}},{{$commission[8]}},{{$commission[9]}},{{$commission[10]}},{{$commission[11]}},{{$commission[12]}}],
                                "backgroundColor": "#1EF2A0",
                                "borderColor": "#1EF2A0"
                              }]
                            },
                            "options": {
                              "scales": {
                                "yAxes": [{
                                  "gridLines": {
                                    "color": "#E4ECEA",
                                    "drawBorder": false,
                                    "zeroLineColor": "#E4ECEA"
                                  },
                                  "ticks": {
                                    "beginAtZero": true,
                                    "stepSize": {{$amount>1?20000:1}},
                                    "fontSize": 12,
                                    "fontColor": "#5A6765",
                                    "fontFamily": "Wd Latin, Wd Arabic, sans-serif",
                                    "padding": 10,
                                    "postfix": " {{\App\CentralLogics\Helpers::currency_symbol()}}"
                                  }
                                }],
                                "xAxes": [{
                                  "gridLines": {
                                    "display": false,
                                    "drawBorder": false
                                  },
                                  "ticks": {
                                    "fontSize": 12,
                                    "fontColor": "#5A6765",
                                    "fontFamily": "Wd Latin, Wd Arabic, sans-serif",
                                    "padding": 5
                                  },
                                  "categoryPercentage": 0.5,
                                  "maxBarThickness": "18"
                                }]
                              },
                              "cornerRadius": 6,
                              "animation": {"duration": 700, "easing": "easeOutQuart"},
                              "tooltips": {
                                "prefix": " ",
                                "hasIndicator": true,
                                "mode": "index",
                                "intersect": false
                              },
                              "hover": {
                                "mode": "nearest",
                                "intersect": true
                              }
                            }
                          }'></canvas>
                </div>
            </div>

            <div class="wd-pair">
                <div class="wd-card">@include('vendor-views.partials._top-selling-items', ['top_sell' => $data['top_sell']])</div>
                <div class="wd-card">@include('vendor-views.partials._most-rated-items', ['most_rated_items' => $data['most_rated_items']])</div>
            </div>

            <div class="wd-promo">
                <span class="wd-round">{{ \App\Support\VendorDesign::icon('grow') }}</span>
                <p><b>{{ __('panel.promo') }}</b>{{ __('panel.promo_about') }}</p>
                <a href="{{ route('vendor.advertisement.create') }}">{{ __('panel.promo_do') }}</a>
            </div>
        </div>
        @else
        <!-- Page Header -->
        <div class="page-header">
            <div class="row align-items-center">
                <div class="col-sm mb-2 mb-sm-0">
                    <h1 class="page-header-title">{{translate('messages.welcome')}}, {{auth('vendor_employee')->user()->f_name}}.</h1>
                    <p class="page-header-text">{{translate('messages.employee_welcome_message')}}</p>
                </div>
            </div>
        </div>
        <!-- End Page Header -->
        @endif
    </div>



@endsection

@push('script')
    <script src="{{asset('public/assets/admin')}}/vendor/chart.js/dist/Chart.min.js"></script>
    <script src="{{asset('public/assets/admin')}}/vendor/chart.js.extensions/chartjs-extensions.js"></script>
    <script
        src="{{asset('public/assets/admin')}}/vendor/chartjs-plugin-datalabels/dist/chartjs-plugin-datalabels.min.js"></script>

@endpush


@push('script_2')
    <script>
"use strict";
        $('#free-trial-modal').modal('show');

        Chart.plugins.unregister(ChartDataLabels);

        $('.js-chart').each(function () {
            $.HSCore.components.HSChartJS.init($(this));
        });

        let updatingChart = $.HSCore.components.HSChartJS.init($('#updatingData'));

        // Numbers count up to their value.
        const countUp = () => {
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            document.querySelectorAll('#order_stats [data-wd-number]').forEach((cell) => {
                const end = Number(cell.textContent);
                if (!end) return;
                const start = performance.now();
                const step = (now) => {
                    const part = Math.min(1, Math.max(0, now - start) / 600);
                    cell.textContent = Math.round(end * (1 - (1 - part) ** 3));
                    if (part < 1) requestAnimationFrame(step);
                };
                requestAnimationFrame(step);
            });
        };
        countUp();

        const periods = document.querySelectorAll('.wd-segments button');
        periods.forEach((button) => button.addEventListener('click', () => {
            const type = button.dataset.period;
            $.post({
                url: '{{ route('vendor.dashboard.order-stats') }}',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                data: { statistics_type: type },
                success: (data) => {
                    periods.forEach((other) => other.setAttribute('aria-pressed', other === button));
                    history.replaceState(null, '', '?statistics_type=' + type);
                    $('#order_stats').html(data.view);
                    countUp();
                },
                error: () => toastr.error(@json(__('panel.failed'))),
            });
        }));

        // Low stock can be put off until the browser is closed.
        const low = document.getElementById('wd-low');
        if (low) {
            low.hidden = document.cookie.includes('stock_out_reminder_close_btn=accepted');
            low.querySelector('button').addEventListener('click', () => {
                low.hidden = true;
                document.cookie = 'stock_out_reminder_close_btn=accepted; path=/';
            });
        }
    </script>
@endpush
