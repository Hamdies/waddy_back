@extends('layouts.vendor.app')

@section('title', translate($counting ? 'messages.menu_count_title' : 'messages.item_list'))

@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('public/assets/admin/css/view-pages/vendor-menu.css') }}?v={{ filemtime(public_path('assets/admin/css/view-pages/vendor-menu.css')) }}">
@endpush

@section('content')
    <div class="content container-fluid" id="menu_page">
        <div class="page-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h1 class="page-header-title mb-0"><i class="tio-filter-list"></i> {{ translate($counting ? 'messages.menu_count_title' : 'messages.item_list') }}
                <span class="badge badge-soft-dark ml-2" id="menu_total"></span></h1>
            @if ($counting)
                <div class="d-flex align-items-center gap-2">
                    <label for="count_low" class="mb-0" title="{{ translate('messages.menu_low_alert_sub') }}">{{ translate('messages.menu_low_alert') }}</label>
                    <input type="text" inputmode="numeric" class="form-control count-input" id="count_low" autocomplete="off">
                </div>
            @else
                <div class="btn--container">
                    @if ($showStock)
                        <a href="{{ route('vendor.item.stock-count') }}" class="btn btn-outline-primary">{{ translate('messages.menu_count_title') }}</a>
                    @endif
                    <a href="{{ route('vendor.item.add-new') }}" class="btn btn--primary"><i class="tio-add-circle"></i> {{ translate('messages.add_new_item') }}</a>
                </div>
            @endif
        </div>

        @if ($counting)
            <div class="alert alert-soft-warning d-none" id="count_feed">{{ translate('messages.menu_count_feed') }}</div>
            <div class="alert alert-soft-info d-none align-items-center justify-content-between gap-2" id="count_restored">
                <span></span>
                <button type="button" class="btn btn-sm btn-white">{{ translate('messages.menu_count_discard') }}</button>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-xl-3 d-none d-xl-block">
                <div class="card menu-categories">
                    <div class="card-header py-3"><h5 class="card-title">{{ translate('messages.categories') }}</h5></div>
                    <div class="list-group list-group-flush" id="menu_categories"></div>
                </div>
            </div>

            <div class="col-xl-9">
                <div class="card">
                    <div class="card-body pb-0">
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <div class="input-group input--group flex-grow-1 menu-search">
                                <input type="search" id="menu_search" class="form-control" maxlength="255" placeholder="{{ translate('messages.menu_search') }}" aria-label="{{ translate('messages.menu_search') }}">
                                <span class="btn btn--secondary" aria-hidden="true"><i class="tio-search"></i></span>
                            </div>
                            <select id="menu_category" class="form-control w-auto d-xl-none" aria-label="{{ translate('messages.category') }}"></select>
                            <select id="menu_sub" class="form-control w-auto d-none" aria-label="{{ translate('messages.sub_category') }}"></select>
                            @if ($showVeg)
                                <select id="menu_type" class="form-control w-auto" aria-label="{{ translate('messages.type') }}">
                                    <option value="all">{{ translate('messages.all') }}</option>
                                    <option value="veg">{{ translate('messages.veg') }}</option>
                                    <option value="non_veg">{{ translate('messages.non_veg') }}</option>
                                </select>
                            @endif
                        </div>
                        <div class="d-flex flex-wrap gap-2" role="group" id="menu_filters">
                            @foreach (['all', 'available', 'low', 'out'] as $filter)
                                <button type="button" class="menu-filter {{ $filter === 'low' ? 'd-none' : '' }}" data-filter="{{ $filter }}">
                                    {{ translate("messages.menu_filter_$filter") }} <span data-count></span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    @if ($counting)
                        <p class="menu-actions mb-0 text-muted">{{ translate('messages.menu_count_help') }}</p>
                    @else
                    <div class="menu-actions" id="menu_actions">
                        <div class="custom-control custom-checkbox">
                            <input type="checkbox" class="custom-control-input" id="menu_check_page">
                            <label class="custom-control-label" for="menu_check_page" id="menu_selected">{{ translate('messages.menu_select_page') }}</label>
                        </div>
                        <button type="button" class="btn btn-link p-0 d-none" id="menu_select_all"></button>
                        <div class="d-none gap-2" id="menu_bulk">
                            <button type="button" class="btn btn-sm btn--primary" id="menu_bulk_on"></button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="menu_bulk_off"></button>
                        </div>
                    </div>
                    @endif

                    <div class="table-responsive" id="menu_table" aria-live="polite">
                        <table class="table table-borderless table-thead-bordered table-align-middle card-table mb-0">
                            <thead class="thead-light">
                                <tr>
                                    @unless ($counting)<th class="menu-check"></th>@endunless
                                    <th>{{ translate('messages.product') }}</th>
                                    @if ($counting)<th>{{ translate('messages.menu_count_shelf') }}</th>@elseif ($showStock)<th>{{ translate('messages.stock') }}</th>@endif
                                    <th>{{ translate('messages.price') }}</th>
                                    @if ($showTax)<th>{{ translate('messages.Vat/Tax') }}</th>@endif
                                    @unless ($counting)
                                        <th class="text-center">{{ translate('messages.Recommended') }}</th>
                                        <th class="text-center">{{ translate('messages.menu_filter_available') }}</th>
                                        <th class="text-center">{{ translate('messages.action') }}</th>
                                    @endunless
                                </tr>
                            </thead>
                            <tbody id="menu_rows"></tbody>
                        </table>
                    </div>
                    <div class="text-center p-5 d-none" id="menu_message">
                        <h5 class="mb-2"></h5>
                        <button type="button" class="btn btn--primary btn-sm d-none" id="menu_retry">{{ translate('messages.menu_try_again') }}</button>
                    </div>
                    <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 d-none" id="menu_footer">
                        <span id="menu_range"></span>
                        <ul class="pagination mb-0" id="menu_pages"></ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <template id="menu_row">
        <tr>
            @unless ($counting)
                <td class="menu-check">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" data-check>
                        <label class="custom-control-label" data-check-label><span class="sr-only">{{ translate('messages.menu_select') }}</span></label>
                    </div>
                </td>
            @endunless
            <td>
                <a class="media align-items-center" data-view>
                    <img class="avatar mr-3" data-image alt="" loading="lazy" width="48" height="48">
                    <div class="media-body menu-name">
                        <h5 class="text-hover-primary mb-0" data-name></h5>
                        <small class="text-muted d-block" data-category></small>
                        <small class="d-block" data-note></small>
                    </div>
                </a>
            </td>
            @if ($counting)
                <td class="text-nowrap">
                    <div class="count-field" data-count-field>
                        <button type="button" class="btn btn-white" data-step="-1" tabindex="-1" aria-label="{{ translate('messages.menu_decrease') }}">−</button>
                        <input type="text" inputmode="numeric" class="form-control count-input" data-count-input autocomplete="off" maxlength="10">
                        <button type="button" class="btn btn-white" data-step="1" tabindex="-1" aria-label="{{ translate('messages.menu_increase') }}">+</button>
                    </div>
                    <button type="button" class="btn btn-link p-0" data-stock title="{{ translate('messages.update_stock') }}"><span data-stock-text></span> <i class="tio-edit"></i></button>
                    <small class="d-block" data-count-note></small>
                </td>
            @elseif ($showStock)
                <td>
                    <button type="button" class="btn btn-link p-0 text-nowrap" data-stock title="{{ translate('messages.update_stock') }}"><span data-stock-text></span> <i class="tio-edit"></i></button>
                </td>
            @endif
            <td class="text-nowrap" data-price></td>
            @if ($showTax)<td data-tax></td>@endif
            @unless ($counting)
            <td>
                <label class="toggle-switch toggle-switch-sm justify-content-center" title="{{ translate('messages.Recommend_to_customers') }}">
                    <input type="checkbox" class="toggle-switch-input" data-recommended>
                    <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                </label>
            </td>
            <td>
                <label class="toggle-switch toggle-switch-sm justify-content-center">
                    <input type="checkbox" class="toggle-switch-input" data-on>
                    <span class="toggle-switch-label"><span class="toggle-switch-indicator"></span></span>
                </label>
            </td>
            <td>
                <div class="btn--container justify-content-center flex-nowrap">
                    <a class="btn btn-sm btn--primary btn-outline-primary action-btn" data-edit title="{{ translate('messages.edit_item') }}"><i class="tio-edit"></i></a>
                    <button type="button" class="btn btn-sm btn--danger btn-outline-danger action-btn" data-delete title="{{ translate('messages.delete_item') }}"><i class="tio-delete-outlined"></i></button>
                </div>
            </td>
            @endunless
        </tr>
    </template>

    @if ($counting)
        <div class="count-bar">
            <span id="count_status" role="status">{{ translate('messages.menu_count_zero_note') }}</span>
            <button type="button" class="btn btn--primary" id="count_save" disabled>{{ translate('messages.menu_count_no_changes') }}</button>
        </div>
    @endif

    <form method="post" id="menu_delete" class="d-none">@csrf @method('delete')</form>

    {{-- Turn on, or mark out of stock and for how long --}}
    <div class="modal fade" id="menu_confirm" tabindex="-1" role="dialog" aria-labelledby="menu_confirm_title">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-body p-4">
                    <h3 class="mb-1" id="menu_confirm_title"></h3>
                    <p class="text-muted" id="menu_confirm_text"></p>
                    <div id="menu_for">
                        @foreach (['2h', 'today', 'manual'] as $for)
                            <label class="menu-for">
                                <input type="radio" name="menu_for" value="{{ $for }}">
                                <span><strong>{{ translate("messages.menu_for_$for") }}</strong><small class="d-block text-muted">{{ translate("messages.menu_for_{$for}_sub") }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    <div class="btn--container justify-content-end mt-4">
                        <button type="button" class="btn btn--reset" data-dismiss="modal">{{ translate('messages.menu_cancel') }}</button>
                        <button type="button" class="btn" id="menu_confirm_yes"></button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="menu-toast d-none" id="menu_toast" role="status">
        <span></span>
        <button type="button" class="btn btn-link p-0">{{ translate('messages.menu_undo') }}</button>
    </div>

    {{-- Add Quantity Modal --}}
    <div class="modal fade update-quantity-modal" id="update-quantity" tabindex="-1">
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pt-0">

                    <form action="{{route('vendor.item.stock-update')}}" method="post">
                        @csrf
                        <div class="mt-2 rest-part w-100"></div>
                        <div class="btn--container justify-content-end">
                            <button type="reset" data-dismiss="modal" aria-label="Close" class="btn btn--reset">{{translate('cancel')}}</button>
                            <button type="submit" id="submit_new_customer" class="btn btn--primary">{{translate('update_stock')}}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('script_2')
    <script>
        window.vendorMenu = {{ Illuminate\Support\Js::from([
            'counting' => $counting,
            'storeId' => $storeId,
            'urls' => ['saveStock' => route('vendor.item.menu.stock'), 'lowAlert' => route('vendor.item.menu.low-alert'),
                'summary' => route('vendor.item.menu.summary'), 'items' => route('vendor.item.menu.items'), 'status' => route('vendor.item.menu.status'),
                'recommended' => route('vendor.item.menu.recommended'), 'stock' => route('vendor.item.get_stock'),
                'view' => route('vendor.item.view', ['id' => '-id-']), 'edit' => route('vendor.item.edit', ['id' => '-id-']), 'delete' => route('vendor.item.delete', ['id' => '-id-'])],
            'noImage' => asset('public/assets/admin/img/160x160/img2.jpg'),
            'locale' => app()->getLocale() === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB',
            'timezone' => config('app.timezone'),
            'text' => collect(['menu_all_categories', 'menu_other', 'menu_all_subs', 'menu_group_out', 'menu_selected', 'menu_select_page', 'menu_select_all_of', 'menu_clear',
                'menu_turn_on_count', 'menu_mark_out_count', 'menu_mark_out_title', 'menu_mark_out_one', 'menu_turn_on_title', 'menu_for_how_long', 'menu_hidden_toast', 'menu_on_toast',
                'menu_bulk_off_toast', 'menu_bulk_on_toast', 'menu_mark_out', 'menu_change_failed', 'menu_list_changed', 'menu_loading', 'menu_load_failed', 'menu_empty', 'menu_empty_search',
                'menu_range', 'menu_only_left', 'menu_no_stock', 'menu_back_on_date', 'menu_out_since', 'menu_hidden_until_on', 'menu_delete_confirm', 'menu_undone', 'yes', 'no',
                'menu_count_was', 'menu_count_out', 'menu_count_low', 'menu_count_in_system', 'menu_count_no_changes', 'menu_count_save', 'menu_count_saved', 'menu_count_saving', 'menu_count_failed', 'menu_count_gone', 'menu_count_restored', 'menu_count_zero_note'])
                ->mapWithKeys(fn ($key) => [$key => translate("messages.$key")]),
        ]) }};
    </script>
    @if ($counting)
        <script src="{{ asset('public/assets/admin/js/view-pages/vendor/stock-count.js') }}?v={{ filemtime(public_path('assets/admin/js/view-pages/vendor/stock-count.js')) }}"></script>
    @endif
    <script src="{{ asset('public/assets/admin/js/view-pages/vendor/menu.js') }}?v={{ filemtime(public_path('assets/admin/js/view-pages/vendor/menu.js')) }}"></script>
@endpush
