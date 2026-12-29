<?php

use App\Http\Middleware\ActAsStore;
use App\Services\AdminPanel\WordList;
use Illuminate\Support\Facades\Route;


Route::group(['namespace' => 'Admin', 'as' => 'admin.'], function () {

    Route::group(['middleware' => ['admin', 'current-module' ]], function () {
        Route::get('get-all-stores', 'VendorController@get_all_stores')->name('get_all_stores');
        Route::get('lang/{locale}', 'LanguageController@lang')->name('lang');
        Route::get('settings', 'TeamDeskController@me')->name('settings');
        Route::post('settings', 'TeamDeskController@saveMe')->name('settings.update');
        Route::post('settings-password', 'TeamDeskController@savePassword')->name('settings-password');
        Route::get('/get-store-data', 'SystemController@store_data')->name('get-store-data');
        Route::post('remove_image', 'BusinessSettingsController@remove_image')->name('remove_image');
        Route::get('system-currency', 'SystemController@system_currency')->name('system_currency');
        //dashboard
        Route::get('/', 'DashboardController@dashboard')->name('dashboard');

        // The frame around every page: counts in the menu, search.
        Route::get('frame/counts', 'FrameController@counts')->name('frame.counts');
        Route::get('frame/find', 'FrameController@find')->name('frame.find');

        // Redesigned admin panel: one page per section, JSON endpoints, and live ops.
        Route::group(['prefix' => 'panel', 'as' => 'panel.'], function () {
            Route::get('/', 'HomeController@index')->name('index');
            Route::get('tickets', 'PanelController@tickets')->name('tickets');
            Route::get('live', 'PanelController@live')->name('live');
            Route::get('{section}', 'PanelController@index')->name('section')->whereIn('section', \App\Support\AdminMenu::sections());
            Route::group(['prefix' => 'api'], function () {
                Route::get('counts', 'PanelController@counts')->name('counts');
                Route::get('settings', 'PanelController@settings')->name('settings');
                Route::post('settings', 'PanelController@saveSettings')->name('settings.save');
                Route::get('live', 'PanelController@liveData')->name('live.data');
                Route::post('live', 'PanelController@liveAction')->name('live.action');
                Route::get('res/{res}', 'PanelController@list')->name('list');
                Route::get('res/{res}/export', 'PanelController@export')->name('export');
                Route::get('res/{res}/new', 'PanelController@blank')->name('blank');
                Route::post('res/{res}', 'PanelController@store')->name('store');
                Route::get('res/{res}/{id}', 'PanelController@show')->name('show');
                Route::put('res/{res}/{id}', 'PanelController@update')->name('update');
                Route::delete('res/{res}/{id}', 'PanelController@destroy')->name('destroy');
                Route::post('res/{res}/{id}/{action}', 'PanelController@action')->name('action');
            });
        });

        // Home's own buttons (AD-3).
        Route::post('home/riders/{zone}', 'HomeController@riders')->name('home.riders');
        Route::post('home/papers', 'HomeController@papers')->name('home.papers');

        // Where the old store pages are now.
        foreach ([
            'store/list' => '', 'store/add' => 'new', 'store/pending-requests' => 'applications', 'store/deny-requests' => 'applications?show=refused',
            'store/edit/{store}' => '{store}/page', 'store/view/{store}/{tab?}/{sub_tab?}' => '{store}', 'transactions/store/view/{store}/{tab?}/{sub_tab?}' => '{store}',
            'panel/merchants' => '', 'panel/verification' => 'papers',
        ] as $before => $now) {
            Route::redirect($before, rtrim("/admin/stores/$now", '/'))->name('moved.' . md5($before));
        }

        // Stores (AD-5): the list, applications, papers, a new store and one store's page.
        Route::group(['prefix' => 'stores', 'as' => 'stores.', 'controller' => 'StoreDeskController'], function () {
            Route::get('/', 'index')->name('index');
            Route::get('file', 'file')->name('file');
            Route::get('new', 'create')->name('new');
            Route::post('new', 'store')->name('store');
            Route::get('zone', 'zone')->name('zone');
            Route::get('applications', 'applications')->name('applications');
            Route::get('papers', 'papers')->name('papers');
            Route::post('papers/{paper}', 'paper')->name('paper')->whereNumber('paper');
            Route::get('papers/{paper}/file', 'paperFile')->name('papers.file')->whereNumber('paper');
            // Vet clinics of the Pets app (AD-7): no stores, only their page.
            Route::group(['prefix' => 'clinics', 'controller' => 'ClinicDeskController', 'where' => ['clinic' => '[0-9]+']], function () {
                Route::get('/', 'index')->name('clinics');
                Route::get('applications', 'applications')->name('clinics.applications');
                Route::get('new', 'create')->name('clinics.new');
                Route::post('/', 'save')->name('clinics.add');
                Route::get('{clinic}', 'show')->name('clinics.show');
                Route::post('{clinic}', 'save')->name('clinics.save');
                Route::post('{clinic}/decide', 'decide')->name('clinics.decide');
                Route::post('{clinic}/turn', 'turn')->name('clinics.turn');
                Route::delete('{clinic}', 'drop')->name('clinics.drop');
            });
            Route::group(['prefix' => '{store}', 'where' => ['store' => '[0-9]+']], function () {
                Route::post('decide', 'decide')->name('decide');
                Route::post('status', 'turn')->name('status');
                Route::post('open', 'open')->name('open');
                Route::post('page', 'page')->name('page');
                Route::post('link', 'link')->name('link');
                Route::post('place', 'place')->name('place');
                Route::post('owner', 'owner')->name('owner');
                Route::post('hours', 'hours')->name('hours');
                Route::post('holiday', 'holiday')->name('holiday');
                Route::delete('holiday/{holiday}', 'holidayGone')->name('holiday.gone');
                Route::post('setup', 'setup')->name('setup');
                Route::post('switch/{switch}', 'flick')->name('switch');
                Route::post('commission', 'commission')->name('commission');
                Route::post('discount', 'discount')->name('discount');
                Route::delete('discount', 'discountGone')->name('discount.gone');
                Route::post('notes', 'note')->name('note');
                Route::delete('notes/{note}', 'noteGone')->name('note.gone')->whereNumber('note');
                Route::delete('/', 'destroy')->name('delete');
                Route::get('{tab?}', 'show')->name('show');
            });
        });

        // Products (AD-5): all stores in one list, approvals, and one store's own list and form as its dashboard has them.
        Route::group(['prefix' => 'products', 'as' => 'products.'], function () {
            Route::get('/', 'ProductDeskController@index')->name('index');
            Route::get('file', 'ProductDeskController@file')->name('file');
            Route::get('pick', 'ProductDeskController@pick')->name('pick');
            Route::get('open/{item}', 'ProductDeskController@open')->name('open')->whereNumber('item');
            Route::get('approvals', 'ProductDeskController@approvals')->name('approvals');
            Route::post('approvals', 'ProductDeskController@decide')->name('decide');
            Route::group(['prefix' => 'store/{store}', 'as' => 'store.', 'where' => ['store' => '[0-9]+', 'id' => '[0-9]+'], 'middleware' => [ActAsStore::class]], function () {
                $vendor = '\\App\\Http\\Controllers\\Vendor\\';
                Route::get('/', $vendor . 'ItemController@list')->name('list');
                Route::get('stock-count', $vendor . 'ItemController@stock_count')->name('stock-count');
                Route::get('add-new', $vendor . 'ProductFormController@create')->name('add-new');
                Route::get('edit/{id}', $vendor . 'ProductFormController@edit')->name('edit');
                Route::post('form', $vendor . 'ProductFormController@save')->name('form.add');
                Route::post('form/{id}', $vendor . 'ProductFormController@save')->name('form.save');
                Route::get('view/{id}', $vendor . 'ItemController@view')->name('view');
                Route::delete('delete/{id}', $vendor . 'ItemController@delete')->name('delete');
                Route::get('menu/summary', $vendor . 'MenuController@summary')->name('menu.summary');
                Route::get('menu/items', $vendor . 'MenuController@items')->name('menu.items');
                Route::put('menu/status', $vendor . 'MenuController@status')->name('menu.status');
                Route::put('menu/stock', $vendor . 'MenuController@stock')->name('menu.stock');
                Route::put('menu/low-alert', $vendor . 'MenuController@lowAlert')->name('menu.low-alert');
                Route::put('menu/recommended', $vendor . 'MenuController@recommended')->name('menu.recommended');
                Route::get('menu/more', $vendor . 'MenuController@more')->name('menu.more');
                Route::put('menu/price', $vendor . 'MenuController@price')->name('menu.price');
                Route::put('menu/prices', $vendor . 'MenuController@prices')->name('menu.prices');
                Route::put('menu/prices/undo', $vendor . 'MenuController@undoPrices')->name('menu.prices.undo');
                Route::put('menu/name', $vendor . 'MenuController@name')->name('menu.name');
                Route::match(['get', 'put'], 'menu/choices', $vendor . 'MenuController@choices')->name('menu.choices');
                Route::get('menu/known', $vendor . 'MenuController@known')->name('menu.known');
                Route::get('menu/source', $vendor . 'MenuController@source')->name('menu.source');
                Route::post('menu/add', $vendor . 'MenuController@add')->name('menu.add');
                Route::match(['get', 'put'], 'menu/photos', $vendor . 'MenuController@photos')->name('menu.photos');
                Route::get('bulk-import', $vendor . 'ItemImportController@index')->name('bulk-import');
                Route::post('bulk-import', $vendor . 'ItemImportController@store')->name('bulk-import.send');
                Route::get('bulk-import/{id}', $vendor . 'ItemImportController@show')->name('bulk-import.show');
                Route::get('bulk-import/{id}/status', $vendor . 'ItemImportController@status')->name('bulk-import.status');
                Route::get('bulk-import/{id}/problems', $vendor . 'ItemImportController@problems')->name('bulk-import.problems');
                Route::get('bulk-export', $vendor . 'ItemController@bulk_export_index')->name('bulk-export-index');
                Route::post('bulk-export', $vendor . 'ItemController@bulk_export_data')->name('bulk-export');
            });
        });

        // The product pages before AD-5: bookmarks and links in mails still find their way.
        Route::get('item/list', 'ProductDeskController@index')->name('moved.items');
        foreach (['item/view/{item}', 'item/edit/{item}', 'transactions/item/view/{item}'] as $before) {
            Route::get($before, 'ProductDeskController@open')->name('moved.' . md5($before))->whereNumber('item');
        }
        foreach ([
            'item/add-new' => 'pick?for=new', 'item/bulk-import' => 'pick?for=upload', 'item/bulk-export' => 'pick?for=upload', 'item/product-gallery' => 'pick', 'item/new/item/list' => 'approvals', 'item/requested/item/view/{id}' => 'approvals', 'panel/products' => '',
            'report/stock-report' => '?show=low', 'transactions/report/stock-report' => '?show=low', 'transactions/report/low-stock-report' => '?show=low',
        ] as $before => $now) {
            Route::redirect($before, '/admin/products' . (in_array($now[0] ?? '?', ['?']) ? $now : "/$now"))->name('moved.' . md5($before));
        }

        // Customer reviews of all stores (AD-5).
        Route::group(['prefix' => 'reviews', 'as' => 'reviews.', 'controller' => 'ReviewDeskController', 'where' => ['review' => '[0-9]+']], function () {
            Route::get('/', 'index')->name('index');
            Route::get('file', 'file')->name('file');
            Route::post('{review}/answer', 'answer')->name('answer');
            Route::post('{review}/turn', 'turn')->name('turn');
        });
        foreach (['item/reviews', 'panel/reviews'] as $before) {
            Route::redirect($before, '/admin/reviews')->name('moved.' . md5($before));
        }

        // The lists that stores and products choose from (AD-5): each has its own right.
        foreach (WordList::LISTS as $list => $about) {
            Route::group(['prefix' => "lists/$list", 'as' => "lists.$list.", 'middleware' => ["module:$about[right]"], 'controller' => 'WordListController', 'where' => ['id' => '[0-9]+']], function () use ($list, $about) {
                Route::get('/', 'index')->name('index')->defaults('list', $list);
                Route::post('/', 'save')->name('add')->defaults('list', $list);
                Route::get('file', 'file')->name('file')->defaults('list', $list);
                if ($about['upload'] ?? false) {
                    Route::post('upload', 'upload')->name('upload')->defaults('list', $list);
                }
                Route::post('{id}/save', 'save')->name('save')->defaults('list', $list);
                Route::post('{id}/set', 'set')->name('set')->defaults('list', $list);
                Route::delete('{id}', 'delete')->name('delete')->defaults('list', $list);
            });
        }

        // The same lists before AD-5.
        foreach ([
            'category/add' => 'categories', 'category/update/{id}' => 'categories', 'category/bulk-import' => 'categories', 'category/bulk-export' => 'categories',
            'cuisine' => 'types', 'cuisine/edit/{id}' => 'types', 'addon' => 'addons', 'addon/edit/{id}' => 'addons', 'addon/bulk-import' => 'addons', 'addon/bulk-export' => 'addons',
            'addon/addon-category' => 'addon-groups', 'unit' => 'units', 'unit/edit/{id}' => 'units', 'attribute' => 'options', 'attribute/edit/{id}' => 'options',
        ] as $before => $now) {
            Route::redirect($before, "/admin/lists/$now")->name('moved.' . md5($before));
        }

        // Money (AD-4). Who may see which payouts is asked in PayoutDesk.
        Route::group(['prefix' => 'money', 'as' => 'money.'], function () {
            Route::get('payouts', 'MoneyController@payouts')->name('payouts');
            Route::get('payouts/file', 'MoneyController@payoutsFile')->name('payouts.file');
            Route::post('payouts/decide', 'MoneyController@decide')->name('payouts.decide');
            Route::post('payouts/sent', 'MoneyController@sent')->name('payouts.sent');
            Route::post('payouts/give', 'MoneyController@give')->name('payouts.give');
            Route::get('cash', 'MoneyController@cash')->name('cash');
            Route::get('cash/file', 'MoneyController@cashFile')->name('cash.file');
            Route::post('cash/collect', 'MoneyController@collect')->name('cash.collect');
            Route::get('methods', 'MoneyController@methods')->name('methods');
            Route::post('methods/save', 'MoneyController@method')->name('methods.save');
            Route::post('methods/set', 'MoneyController@methodSet')->name('methods.set');
            Route::get('reports/{which}', 'MoneyReportController@show')->name('reports');
            Route::get('taxes/{which}', 'MoneyReportController@taxes')->name('taxes');
        });

        // The money pages before AD-4: bookmarks still find their way.
        foreach ([
            'transactions' => 'reports/money', 'report/transaction-report' => 'reports/money', 'transactions/report/day-wise-report' => 'reports/money',
            'report/order-report' => 'reports/orders', 'transactions/report/order-report' => 'reports/orders',
            'report/item-wise-report' => 'reports/products', 'transactions/report/item-wise-report' => 'reports/products',
            'report/expense-report' => 'reports/expenses', 'transactions/report/expense-report' => 'reports/expenses',
            'report/store-wise-report' => 'reports/stores', 'transactions/report/store-wise-report' => 'reports/stores',
            'report/store-wise-sales-report' => 'reports/products', 'transactions/report/store-wise-sales-report' => 'reports/products',
            'report/store-wise-order-report' => 'reports/orders', 'transactions/report/store-wise-order-report' => 'reports/orders',
            'transactions/report/disbursement-report/{tab?}' => 'reports/payouts',
            'transactions/report/get-tax-export' => 'taxes/waddy', 'transactions/report/get-tax-list' => 'taxes/waddy', 'transactions/report/get-tax-details' => 'taxes/waddy', 'transactions/report/parcel-wise-taxes' => 'taxes/waddy',
            'transactions/report/vendor-wise-taxes' => 'taxes/stores', 'transactions/report/vendor-tax-report' => 'taxes/stores',
            'store/withdraw_list' => 'payouts', 'transactions/store/withdraw_list' => 'payouts',
            'store/withdraw-view/{id}/{seller}' => 'payouts', 'transactions/store/withdraw-view/{id}/{seller}' => 'payouts',
            'transactions/store-disbursement/list' => 'payouts', 'transactions/store-disbursement/details/{id}' => 'payouts',
            'transactions/dm-disbursement/list' => 'payouts?who=rider', 'transactions/dm-disbursement/details/{id}' => 'payouts?who=rider',
            'transactions/provide-deliveryman-earnings' => 'payouts?who=rider', 'transactions/provide-deliveryman-earnings/{id}' => 'payouts?who=rider',
            'transactions/account-transaction/list' => 'cash', 'transactions/account-transaction/details/{id}' => 'cash?show=taken',
            'transactions/withdraw-method/list' => 'methods', 'transactions/withdraw-method/create' => 'methods', 'transactions/withdraw-method/edit/{id}' => 'methods',
            'panel/payouts' => 'payouts',
        ] as $before => $now) {
            Route::redirect($before, "/admin/money/$now")->name('moved.' . md5($before));
        }

        // People (AD-6): customers, their wallets, and what comes in from the website.
        Route::group(['prefix' => 'people', 'as' => 'people.', 'where' => ['customer' => '[0-9]+', 'rider' => '[0-9]+', 'review' => '[0-9]+', 'vehicle' => '[0-9]+', 'bonus' => '[0-9]+', 'message' => '[0-9]+', 'email' => '[0-9]+']], function () {
            Route::get('customers', 'CustomerDeskController@index')->name('customers');
            Route::get('customers/file', 'CustomerDeskController@file')->name('customers.file');
            Route::post('customers/{customer}/block', 'CustomerDeskController@turn')->name('customer.block');
            Route::post('customers/{customer}/details', 'CustomerDeskController@details')->name('customer.details');
            Route::post('customers/{customer}/give', 'CustomerDeskController@give')->name('customer.give');
            Route::post('customers/{customer}/xp', 'CustomerDeskController@giveXp')->name('customer.xp');
            Route::get('customers/{customer}/{tab?}', 'CustomerDeskController@show')->name('customer');
            Route::get('wallets/{which}', 'WalletDeskController@moves')->name('wallets');
            Route::get('bonuses', 'WalletDeskController@bonuses')->name('bonuses');
            Route::post('bonuses', 'WalletDeskController@saveBonus')->name('bonuses.add');
            Route::post('bonuses/{bonus}', 'WalletDeskController@saveBonus')->name('bonuses.save');
            Route::post('bonuses/{bonus}/turn', 'WalletDeskController@turnBonus')->name('bonuses.turn');
            Route::delete('bonuses/{bonus}', 'WalletDeskController@dropBonus')->name('bonuses.drop');
            Route::get('messages', 'WebMessageController@index')->name('messages');
            Route::post('messages/{message}/reply', 'WebMessageController@reply')->name('messages.reply');
            Route::post('messages/{message}/set', 'WebMessageController@set')->name('messages.set');
            Route::delete('messages/{message}', 'WebMessageController@drop')->name('messages.drop');
            Route::get('emails', 'WebMessageController@emails')->name('emails');
            Route::get('emails/file', 'WebMessageController@emailsFile')->name('emails.file');
            Route::delete('emails/{email}', 'WebMessageController@dropEmail')->name('emails.drop');

            Route::get('riders', 'RiderDeskController@index')->name('riders');
            Route::get('riders/file', 'RiderDeskController@file')->name('riders.file');
            Route::get('riders/applications', 'RiderDeskController@applications')->name('riders.applications');
            Route::post('riders/{rider}/decide', 'RiderDeskController@decide')->name('riders.decide');
            Route::get('riders/new', 'RiderDeskController@create')->name('riders.new');
            Route::post('riders/new', 'RiderDeskController@store')->name('riders.add');
            Route::get('riders/reviews', 'RiderThingsController@reviews')->name('riders.reviews');
            Route::get('riders/reviews/file', 'RiderThingsController@reviewsFile')->name('riders.reviews.file');
            Route::post('riders/reviews/{review}/turn', 'RiderThingsController@turnReview')->name('riders.reviews.turn');
            Route::get('riders/vehicles', 'RiderThingsController@vehicles')->name('riders.vehicles');
            Route::post('riders/vehicles', 'RiderThingsController@saveVehicle')->name('riders.vehicles.add');
            Route::post('riders/vehicles/{vehicle}', 'RiderThingsController@saveVehicle')->name('riders.vehicles.save');
            Route::post('riders/vehicles/{vehicle}/turn', 'RiderThingsController@turnVehicle')->name('riders.vehicles.turn');
            Route::delete('riders/vehicles/{vehicle}', 'RiderThingsController@dropVehicle')->name('riders.vehicles.drop');
            Route::post('riders/{rider}/block', 'RiderDeskController@turn')->name('rider.block');
            Route::post('riders/{rider}/details', 'RiderDeskController@details')->name('rider.details');
            Route::delete('riders/{rider}', 'RiderDeskController@drop')->name('rider.drop');
            Route::get('riders/{rider}/{tab?}', 'RiderDeskController@show')->name('rider');
        });

        // Waddy's own people and what they may open.
        Route::group(['prefix' => 'team', 'as' => 'team.', 'where' => ['person' => '[0-9]+', 'role' => '[0-9]+']], function () {
            Route::get('/', 'TeamDeskController@index')->name('index');
            Route::post('/', 'TeamDeskController@add')->name('add');
            Route::get('file', 'TeamDeskController@file')->name('file');
            Route::get('roles', 'TeamDeskController@roles')->name('roles');
            Route::post('roles', 'TeamDeskController@addRole')->name('roles.add');
            Route::post('roles/{role}', 'TeamDeskController@saveRole')->name('roles.save');
            Route::delete('roles/{role}', 'TeamDeskController@dropRole')->name('roles.drop');
            Route::post('{person}', 'TeamDeskController@save')->name('save');
            Route::post('{person}/out', 'TeamDeskController@out')->name('out');
            Route::delete('{person}', 'TeamDeskController@drop')->name('drop');
        });
        foreach (['users/employee' => 'team', 'users/employee/store' => 'team?add=1', 'users/employee/edit/{id}' => 'team', 'users/employee/export' => 'team', 'panel/admins' => 'team',
            'users/custom-role' => 'team/roles', 'users/custom-role/create' => 'team/roles', 'users/custom-role/edit/{id}' => 'team/roles'] as $before => $now) {
            Route::redirect($before, "/admin/$now")->name('moved.' . md5($before));
        }

        // Offers (AD-7): each page has its own right.
        Route::group(['prefix' => 'grow', 'as' => 'grow.', 'where' => ['coupon' => '[0-9]+', 'offer' => '[0-9]+', 'banner' => '[0-9]+', 'campaign' => '[0-9]+', 'store' => '[0-9]+', 'product' => '[0-9]+', 'sale' => '[0-9]+', 'row' => '[0-9]+', 'ad' => '[0-9]+', 'note' => '[0-9]+', 'level' => '[0-9]+', 'prize' => '[0-9]+', 'challenge' => '[0-9]+', 'box' => '[0-9]+', 'hand' => '[0-9]+']], function () {
            Route::get('pick/{what}', 'GrowPickController')->name('pick');
            Route::get('searches', 'SearchDeskController@index')->name('searches');
            Route::post('searches', 'SearchDeskController@turn')->name('searches.turn');
            Route::group(['prefix' => 'coupons', 'middleware' => 'module:coupon'], function () {
                Route::get('/', 'CouponDeskController@index')->name('coupons');
                Route::post('/', 'CouponDeskController@save')->name('coupons.add');
                Route::get('file', 'CouponDeskController@file')->name('coupons.file');
                Route::get('code', 'CouponDeskController@code')->name('coupons.code');
                Route::post('{coupon}', 'CouponDeskController@save')->name('coupons.save');
                Route::post('{coupon}/turn', 'CouponDeskController@turn')->name('coupons.turn');
                Route::delete('{coupon}', 'CouponDeskController@drop')->name('coupons.drop');
            });
            Route::group(['prefix' => 'cashback', 'middleware' => 'module:cashback'], function () {
                Route::get('/', 'CashbackDeskController@index')->name('cashback');
                Route::post('/', 'CashbackDeskController@save')->name('cashback.add');
                Route::post('{offer}', 'CashbackDeskController@save')->name('cashback.save');
                Route::post('{offer}/turn', 'CashbackDeskController@turn')->name('cashback.turn');
                Route::delete('{offer}', 'CashbackDeskController@drop')->name('cashback.drop');
            });
            Route::group(['prefix' => 'banners', 'middleware' => 'module:banner'], function () {
                Route::get('/', 'BannerDeskController@index')->name('banners');
                Route::post('/', 'BannerDeskController@save')->name('banners.add');
                Route::post('{banner}', 'BannerDeskController@save')->name('banners.save');
                Route::post('{banner}/turn', 'BannerDeskController@turn')->name('banners.turn');
                Route::delete('{banner}', 'BannerDeskController@drop')->name('banners.drop');
            });
            Route::group(['middleware' => 'module:campaign'], function () {
                Route::get('campaigns', 'CampaignDeskController@index')->name('campaigns');
                Route::post('campaigns', 'CampaignDeskController@save')->name('campaigns.add');
                Route::post('campaigns/{campaign}', 'CampaignDeskController@save')->name('campaigns.save');
                Route::post('campaigns/{campaign}/turn', 'CampaignDeskController@turn')->name('campaigns.turn');
                Route::delete('campaigns/{campaign}', 'CampaignDeskController@drop')->name('campaigns.drop');
                Route::post('campaigns/{campaign}/stores', 'CampaignDeskController@join')->name('campaigns.join');
                Route::post('campaigns/{campaign}/stores/{store}', 'CampaignDeskController@answer')->name('campaigns.answer');
                Route::post('campaign-products/{product}/turn', 'CampaignDeskController@turnProduct')->name('campaigns.product.turn');
                Route::delete('campaign-products/{product}', 'CampaignDeskController@dropProduct')->name('campaigns.product.drop');
                Route::get('sales', 'SaleDeskController@index')->name('sales');
                Route::post('sales', 'SaleDeskController@save')->name('sales.add');
                Route::get('sales/{sale}', 'SaleDeskController@show')->name('sales.show');
                Route::post('sales/{sale}', 'SaleDeskController@save')->name('sales.save');
                Route::post('sales/{sale}/turn', 'SaleDeskController@turn')->name('sales.turn');
                Route::delete('sales/{sale}', 'SaleDeskController@drop')->name('sales.drop');
                Route::post('sales/{sale}/products', 'SaleDeskController@saveItem')->name('sales.item.add');
                Route::post('sales/{sale}/products/{row}', 'SaleDeskController@saveItem')->name('sales.item.save');
                Route::post('sales/{sale}/products/{row}/turn', 'SaleDeskController@turnItem')->name('sales.item.turn');
                Route::delete('sales/{sale}/products/{row}', 'SaleDeskController@dropItem')->name('sales.item.drop');
            });
            Route::group(['prefix' => 'ads', 'middleware' => 'module:advertisement'], function () {
                Route::get('/', 'AdDeskController@index')->name('ads');
                Route::post('/', 'AdDeskController@save')->name('ads.add');
                Route::post('{ad}', 'AdDeskController@save')->name('ads.save');
                Route::post('{ad}/decide', 'AdDeskController@decide')->name('ads.decide');
                Route::post('{ad}/paid', 'AdDeskController@paid')->name('ads.paid');
                Route::delete('{ad}', 'AdDeskController@drop')->name('ads.drop');
            });
            Route::group(['prefix' => 'push', 'middleware' => 'module:notification'], function () {
                Route::get('/', 'PushDeskController@index')->name('push');
                Route::post('/', 'PushDeskController@send')->name('push.send');
                Route::post('{note}/turn', 'PushDeskController@turn')->name('push.turn');
                Route::delete('{note}', 'PushDeskController@drop')->name('push.drop');
            });
            Route::group(['prefix' => 'xp', 'middleware' => 'module:customer_management'], function () {
                Route::get('/', 'XpDeskController@levels')->name('xp');
                Route::post('levels/{level}', 'XpDeskController@saveLevel')->name('xp.level.save');
                Route::post('levels/{level}/turn', 'XpDeskController@turnLevel')->name('xp.level.turn');
                Route::post('levels/{level}/prizes', 'XpDeskController@savePrize')->name('xp.prize.add');
                Route::post('levels/{level}/prizes/{prize}', 'XpDeskController@savePrize')->name('xp.prize.save');
                Route::post('levels/{level}/prizes/{prize}/turn', 'XpDeskController@turnPrize')->name('xp.prize.turn');
                Route::delete('levels/{level}/prizes/{prize}', 'XpDeskController@dropPrize')->name('xp.prize.drop');
                Route::get('challenges', 'XpDeskController@challenges')->name('xp.challenges');
                Route::post('challenges', 'XpDeskController@saveChallenge')->name('xp.challenges.add');
                Route::post('challenges/{challenge}', 'XpDeskController@saveChallenge')->name('xp.challenges.save');
                Route::post('challenges/{challenge}/turn', 'XpDeskController@turnChallenge')->name('xp.challenges.turn');
                Route::delete('challenges/{challenge}', 'XpDeskController@dropChallenge')->name('xp.challenges.drop');
                Route::get('people', 'XpDeskController@people')->name('xp.people');
                Route::get('rules', 'XpDeskController@rules')->name('xp.rules');
                Route::post('rules', 'XpDeskController@saveRules')->name('xp.rules.save');
            });
            Route::group(['prefix' => 'scratch', 'middleware' => 'module:customer_management'], function () {
                Route::get('/', 'ScratchDeskController@index')->name('scratch');
                Route::post('/', 'ScratchDeskController@save')->name('scratch.add');
                Route::post('rules', 'ScratchDeskController@rules')->name('scratch.rules');
                Route::get('{box}', 'ScratchDeskController@show')->name('scratch.show');
                Route::get('{box}/file', 'ScratchDeskController@file')->name('scratch.file');
                Route::post('{box}/turn', 'ScratchDeskController@turn')->name('scratch.turn');
                Route::post('{box}/day', 'ScratchDeskController@extend')->name('scratch.day');
                Route::post('{box}/hands', 'ScratchDeskController@hand')->name('scratch.hand');
                Route::delete('{box}/hands/{hand}', 'ScratchDeskController@dropHand')->name('scratch.hand.drop');
            });
            Route::group(['prefix' => 'spots', 'middleware' => 'module:spots'], function () {
                Route::get('/', 'SpotRaceController@week')->name('spots');
                Route::post('close', 'SpotRaceController@close')->name('spots.close');
                Route::get('winners', 'SpotRaceController@winners')->name('spots.winners');
                Route::post('vouchers/{voucher}/used', 'SpotRaceController@used')->name('spots.voucher.used');
                Route::get('rules', 'SpotRaceController@rules')->name('spots.rules');
                Route::post('rules', 'SpotRaceController@saveRules')->name('spots.rules.save');
                Route::get('places', 'SpotPlaceController@index')->name('spots.places');
                Route::get('places/new', 'SpotPlaceController@create')->name('spots.places.new');
                Route::post('places', 'SpotPlaceController@save')->name('spots.places.add');
                Route::get('places/{place}', 'SpotPlaceController@show')->name('spots.place');
                Route::post('places/{place}', 'SpotPlaceController@save')->name('spots.place.save');
                Route::post('places/{place}/turn', 'SpotPlaceController@turn')->name('spots.place.turn');
                Route::post('places/{place}/link', 'SpotPlaceController@link')->name('spots.place.link');
                Route::delete('places/{place}', 'SpotPlaceController@drop')->name('spots.place.drop');
                Route::post('places/{place}/pictures', 'SpotPlaceController@addPicture')->name('spots.place.picture');
                Route::delete('places/{place}/pictures/{picture}', 'SpotPlaceController@dropPicture')->name('spots.place.picture.drop');
                Route::get('lists', 'SpotPlaceController@lists')->name('spots.lists');
                Route::post('lists/{list}', 'SpotPlaceController@saveRow')->name('spots.lists.add')->whereIn('list', ['kinds', 'areas']);
                Route::post('lists/{list}/{row}', 'SpotPlaceController@saveRow')->name('spots.lists.save')->whereIn('list', ['kinds', 'areas']);
                Route::post('lists/{list}/{row}/turn', 'SpotPlaceController@turnRow')->name('spots.lists.turn')->whereIn('list', ['kinds', 'areas']);
                Route::delete('lists/{list}/{row}', 'SpotPlaceController@dropRow')->name('spots.lists.drop')->whereIn('list', ['kinds', 'areas']);
                Route::get('votes', 'SpotVoiceController@votes')->name('spots.votes');
                Route::post('votes/{vote}/count', 'SpotVoiceController@count')->name('spots.votes.count');
                Route::get('reviews', 'SpotVoiceController@reviews')->name('spots.reviews');
                Route::post('reviews/{review}/turn', 'SpotVoiceController@turnReview')->name('spots.reviews.turn');
                Route::delete('reviews/{review}', 'SpotVoiceController@dropReview')->name('spots.reviews.drop');
                Route::get('ideas', 'SpotVoiceController@ideas')->name('spots.ideas');
                Route::post('ideas/{idea}/refuse', 'SpotVoiceController@refuse')->name('spots.ideas.refuse');
                Route::delete('ideas/{idea}', 'SpotVoiceController@dropIdea')->name('spots.ideas.drop');
            });
        });
        foreach (['coupon' => 'coupons', 'coupon/edit/{id}' => 'coupons', 'coupon/view/{id}' => 'coupons', 'panel/promotions' => 'coupons', 'users/cashback' => 'cashback', 'users/cashback/edit/{id}' => 'cashback',
            'banner' => 'banners', 'banner/edit/{id}' => 'banners', 'promotional-banner/{any}/{id?}' => 'banners',
            'campaign/{type}/list' => 'campaigns', 'campaign/{type}/add-new' => 'campaigns', 'campaign/{type}/edit/{id}' => 'campaigns', 'campaign/{type}/view/{id}' => 'campaigns',
            'flash-sale/add-new' => 'sales', 'flash-sale/edit/{id}' => 'sales', 'flash-sale/add-product/{sale}' => 'sales/{sale}',
            'advertisement' => 'ads', 'advertisement/requests' => 'ads?show=waiting', 'advertisement/create' => 'ads?add=1', 'advertisement/details/{id}' => 'ads', 'advertisement/{id}/edit' => 'ads', 'advertisement/copy-advertisement/{id}' => 'ads',
            'notification/add-new' => 'push', 'notification' => 'push', 'notification/edit/{id}' => 'push', 'notification/update/{id}' => 'push',
            'users/customer/xp/levels' => 'xp', 'users/customer/xp/levels/edit/{id}' => 'xp', 'users/customer/xp/challenges' => 'xp/challenges', 'users/customer/xp/challenges/edit/{id}' => 'xp/challenges', 'users/customer/xp/settings' => 'xp/rules',
            'users/customer/xp/users' => 'xp/people', 'users/customer/xp/monitoring' => 'xp/people?show=week', 'users/customer/scratch-cards' => 'scratch', 'users/customer/scratch-cards/{box}' => 'scratch/{box}',
            'panel/spots' => 'spots', 'panel/spotPlaces' => 'spots/places', 'panel/spotVotes' => 'spots/votes', 'panel/spotReviews' => 'spots/reviews', 'panel/spotSubmissions' => 'spots/ideas', 'panel/spotWinners' => 'spots/winners',
            'panel/spotPrizes' => 'spots/winners?show=open', 'panel/spotVoters' => 'spots/votes?show=people', 'panel/spotTools' => 'spots/rules',
            'places' => 'spots/places', 'places/create' => 'spots/places/new', 'places/categories/{any?}/{edit?}' => 'spots/lists', 'places/zones/{any?}/{edit?}' => 'spots/lists', 'places/leaderboard' => 'spots', 'places/leaderboard/votes' => 'spots/votes',
            'places/banners/{any?}/{edit?}' => 'spots', 'places/offers/{any?}/{edit?}' => 'spots', 'places/submissions/{idea?}' => 'spots/ideas', 'places/prizes' => 'spots/winners?show=open', 'places/{place}' => 'spots/places/{place}', 'places/{place}/edit' => 'spots/places/{place}'] as $before => $now) {
            Route::redirect($before, "/admin/grow/$now")->name('moved.' . md5($before));
        }

        // The same pages before AD-6: bookmarks and links in mails still find their way.
        foreach (['customer', 'users/customer'] as $place) {
            foreach ([
                'list' => 'customers', 'view/{customer}' => 'customers/{customer}', 'subscribed' => 'emails', 'wallet/add-fund' => 'customers', 'wallet/report' => 'wallets/money', 'loyalty-point/report' => 'wallets/points',
                'wallet/bonus' => 'bonuses', 'wallet/bonus/edit/{id}' => 'bonuses',
            ] as $before => $now) {
                Route::redirect("$place/$before", "/admin/people/$now")->name('moved.' . md5("$place/$before"));
            }
            Route::redirect("$place/settings", '/admin/business-settings/business-setup/customer')->name('moved.' . md5("$place/settings"));
        }
        foreach (['transactions/customer/view/{customer}' => 'customers/{customer}', 'users/customer/xp/users/{customer}' => 'customers/{customer}/xp', 'panel/customers' => 'customers', 'users/contact/contact-list' => 'messages', 'users/contact/contact-view/{id}' => 'messages',
            'users' => 'customers', 'panel/couriers' => 'riders', 'users/delivery-man' => 'riders', 'users/delivery-man/list' => 'riders', 'users/delivery-man/add' => 'riders/new', 'users/delivery-man/new' => 'riders/applications', 'users/delivery-man/deny' => 'riders/applications?show=refused',
            'users/delivery-man/preview/{rider}/{tab?}' => 'riders/{rider}', 'users/delivery-man/update/{rider}' => 'riders/{rider}/details', 'users/delivery-man/reviews/list' => 'riders/reviews', 'users/delivery-man/vehicle' => 'riders/vehicles',
            'users/delivery-man/vehicle/{any}/{id?}' => 'riders/vehicles'] as $before => $now) {
            Route::redirect($before, "/admin/people/$now")->name('moved.' . md5($before));
        }

        // Vet clinics before AD-7.
        foreach (['' => '', 'create' => '/new', '{clinic}' => '/{clinic}', '{clinic}/edit' => '/{clinic}'] as $before => $now) {
            Route::redirect(rtrim("vet-clinics/$before", '/'), "/admin/stores/clinics$now")->name('moved.' . md5("vet-clinics/$before"));
        }

        Route::get('maintenance-mode', 'SystemController@maintenance_mode')->name('maintenance-mode');
        Route::get('ramadan-mode', 'SystemController@ramadan_mode')->name('ramadan-mode');
        Route::get('landing-page', 'SystemController@landing_page')->name('landing-page');

        Route::group(['prefix' => 'parcel', 'as' => 'parcel.', 'middleware' => ['module:parcel']], function () {
            Route::get('category/status/{id}/{status}', 'ParcelCategoryController@status')->name('category.status');
            Route::resource('category', 'ParcelCategoryController');
            Route::get('orders/{status}', 'ParcelController@orders')->name('orders');
            Route::get('orders/export/{status}/{file_type}', 'ParcelController@parcel_orders_export')->name('parcel_orders_export');
            Route::get('details/{id}', 'ParcelController@order_details')->name('order.details');
            Route::get('settings', 'ParcelController@settings')->name('settings');
            Route::post('settings', 'ParcelController@update_settings')->name('update.settings');
            Route::get('dispatch/{status}', 'ParcelController@dispatch_list')->name('list');
            Route::post('instruction', 'ParcelController@instruction')->name('instruction');
            Route::get('/instruction/{id}/{status}', 'ParcelController@instruction_status')->name('instruction_status');
            Route::put('instruction_edit/', 'ParcelController@instruction_edit')->name('instruction_edit');
            Route::delete('instruction_delete/{id}', 'ParcelController@instruction_delete')->name('instruction_delete');
        });

        Route::group(['prefix' => 'dashboard-stats', 'as' => 'dashboard-stats.'], function () {
            Route::post('order', 'DashboardController@order')->name('order');
            Route::post('zone', 'DashboardController@zone')->name('zone');
            Route::post('user-overview', 'DashboardController@user_overview')->name('user-overview');
            Route::post('commission-overview', 'DashboardController@commission_overview')->name('commission-overview');
        });

        Route::post('item/variant-price', 'ItemController@variant_price')->name('item.variant-price');

        Route::group(['prefix' => 'item', 'as' => 'item.', 'middleware' => ['module:item']], function () {
            Route::post('variant-combination', 'ItemController@variant_combination')->name('variant-combination');


            //ajax request
            Route::get('get-categories', 'ItemController@get_categories')->name('get-categories');
            Route::get('get-items', 'ItemController@get_items')->name('getitems');
            Route::post('food-variation-generate', 'ItemController@food_variation_generator')->name('food-variation-generate');
            Route::post('variation-generate', 'ItemController@variation_generator')->name('variation-generate');

            // Master catalogue (docs/catalog_plan.md)
            Route::group(['prefix' => 'catalog', 'as' => 'catalog.'], function () {
                Route::get('/', 'CatalogController@index')->name('index');
                Route::get('create', 'CatalogController@create')->name('create');
                Route::post('/', 'CatalogController@store')->name('store');
                Route::get('{id}', 'CatalogController@edit')->whereNumber('id')->name('edit');
                Route::post('{id}', 'CatalogController@update')->whereNumber('id')->name('update');
                Route::post('{id}/listings', 'CatalogController@addToStores')->whereNumber('id')->name('add-to-stores');
                Route::get('{id}/merge', 'CatalogController@mergePreview')->whereNumber('id')->name('merge-preview');
                Route::post('{id}/merge', 'CatalogController@merge')->whereNumber('id')->name('merge');
            });

            // Grocers' price and stock files (StoreFeedService)
            Route::group(['prefix' => 'feeds', 'as' => 'feeds.'], function () {
                Route::get('/', 'StoreFeedController@index')->name('index');
                Route::post('/', 'StoreFeedController@store')->name('store');
                Route::get('{id}', 'StoreFeedController@show')->whereNumber('id')->name('show');
                Route::post('{id}', 'StoreFeedController@update')->whereNumber('id')->name('update');
                Route::post('{id}/upload', 'StoreFeedController@upload')->whereNumber('id')->name('upload');
                Route::get('{id}/files/{file}', 'StoreFeedController@file')->whereNumber(['id', 'file'])->name('file');
                Route::post('{id}/files/{file}/rerun', 'StoreFeedController@rerun')->whereNumber(['id', 'file'])->name('rerun');
                Route::post('{id}/products/{product}', 'StoreFeedController@match')->whereNumber(['id', 'product'])->name('match');
            });
        });

        Route::group(['prefix' => 'message', 'as' => 'message.'], function () {
            Route::get('list', 'ConversationController@list')->name('list');
            Route::get('with/{kind}/{id}', 'ConversationController@with')->name('with');
            Route::get('news/{id}', 'ConversationController@news')->name('news');
            Route::post('send', 'ConversationController@send')->name('send');
            Route::post('set/{id}', 'ConversationController@set')->name('set');
            Route::post('close-old', 'ConversationController@closeOld')->name('close-old');
            Route::get('view/{conversation_id}/{user_id}', 'ConversationController@view')->name('view');
        });




        Route::group(['prefix' => 'store', 'as' => 'store.'], function () {
            Route::get('get-stores', 'VendorController@get_stores')->name('get-stores');
            Route::get('get-addons', 'VendorController@get_addons')->name('get_addons');
            Route::group(['middleware' => ['module:store']], function () {



                Route::get('recommended-store', 'VendorController@recommended_store')->name('recommended_store');
                Route::get('recommended-store-add', 'VendorController@recommended_store_add')->name('recommended_store_add');
                Route::get('recommended-store-status/{id}/{status}', 'VendorController@recommended_store_status')->name('recommended_store_status');
                Route::delete('recommended-store-remove/{id}', 'VendorController@recommended_store_remove')->name('recommended_store_remove');
                Route::get('shuffle-recommended-store/{status}', 'VendorController@shuffle_recommended_store')->name('shuffle_recommended_store');

                Route::get('selected-stores', 'VendorController@selected_stores')->name('selected_stores');


                //Import and export
                Route::get('bulk-import', 'VendorController@bulk_import_index')->name('bulk-import');
                Route::post('bulk-import', 'VendorController@bulk_import_data');
                Route::get('bulk-export', 'VendorController@bulk_export_index')->name('bulk-export-index');
                Route::post('bulk-export', 'VendorController@bulk_export_data')->name('bulk-export');
            });

        });

        Route::get('order/generate-invoice/{id}', 'OrderController@generate_invoice')->name('order.generate-invoice');
        Route::get('order/print-invoice/{id}', 'OrderController@print_invoice')->name('order.print-invoice');
        Route::get('order/status', 'OrderController@status')->name('order.status');
        // Failed card refund (noon, NP-18): send again, or credit the wallet instead.
        Route::post('order/card-refund/{id}/retry', 'OrderController@card_refund_retry')->name('order.card-refund.retry');
        Route::post('order/card-refund/{id}/wallet', 'OrderController@card_refund_wallet')->name('order.card-refund.wallet');
        Route::get('order/offline-payment', 'OrderController@offline_payment')->name('order.offline_payment');
        // Orders (AD-2): the board of all stores, one order, refunds and complaints, bank transfers.
        Route::group(['prefix' => 'orders', 'as' => 'orders.'], function () {
            Route::get('/', 'OrderDeskController@board')->name('board');
            Route::get('data', 'OrderDeskController@data')->name('data');
            Route::get('refunds', 'OrderDeskController@refunds')->name('refunds');
            Route::get('transfers', 'OrderDeskController@transfers')->name('transfers');
            Route::get('open/{which}', 'OrderDeskController@open')->name('open');
            Route::get('{id}', 'OrderDeskController@show')->name('show')->whereNumber('id');
            Route::get('{id}/panel', 'OrderDeskController@panel')->name('panel')->whereNumber('id');
            Route::get('{id}/receipt', 'OrderDeskController@receipt')->name('receipt')->whereNumber('id');
            Route::post('{id}/step', 'OrderDeskController@step')->name('step');
            Route::post('{id}/give', 'OrderDeskController@give')->name('give');
            Route::post('{id}/refund', 'OrderDeskController@refund')->name('refund');
            Route::post('{id}/decide', 'OrderDeskController@decide')->name('decide');
            Route::post('{id}/transfer', 'OrderDeskController@transfer')->name('transfer');
            Route::post('{id}/address', 'OrderDeskController@address')->name('address');
            Route::post('{id}/reference', 'OrderDeskController@reference')->name('reference');
            Route::post('{id}/proof', 'OrderDeskController@proof')->name('proof');
            Route::post('{id}/proof/remove', 'OrderDeskController@removeProof')->name('proof.remove');
            Route::post('card-refund/{id}', 'OrderDeskController@card')->name('card');
            Route::post('pause/{store}', 'OrderDeskController@pause')->name('pause');
        });
        Route::group(['prefix' => 'order', 'as' => 'order.', 'middleware' => ['module:order']], function () {
            Route::get('list/{status}', 'OrderDeskController@old')->name('list');
            Route::get('details/{id}', 'OrderController@details')->name('details');
            Route::get('all-details/{id}', 'OrderController@details')->name('all-details');
            // Q-5: why this order has (no) rider, loaded on demand.
            Route::get('dispatch-explain/{id}', 'OrderController@dispatch_explain')->name('dispatch-explain');

            // Route::put('status-update/{id}', 'OrderController@status')->name('status-update');
            Route::post('update-shipping/{order}', 'OrderController@update_shipping')->name('update-shipping');

            Route::get('add-delivery-man/{order_id}/{delivery_man_id}', 'OrderController@add_delivery_man')->name('add-delivery-man');

            Route::post('add-payment-ref-code/{id}', 'OrderController@add_payment_ref_code')->name('add-payment-ref-code');
            Route::post('add-order-proof/{id}', 'OrderController@add_order_proof')->name('add-order-proof');
            Route::get('remove-proof-image', 'OrderController@remove_proof_image')->name('remove-proof-image');
            Route::get('store-filter/{store_id}', 'OrderController@restaurnt_filter')->name('store-filter');
            Route::get('filter/reset', 'OrderController@filter_reset');
            Route::post('filter', 'OrderController@filter')->name('filter');
            Route::get('search', 'OrderController@search')->name('search');
            //order update
            Route::post('add-to-cart', 'OrderController@add_to_cart')->name('add-to-cart');
            Route::post('remove-from-cart', 'OrderController@remove_from_cart')->name('remove-from-cart');
            Route::get('update/{order}', 'OrderController@update')->name('update');
            Route::get('edit-order/{order}', 'OrderController@edit')->name('edit');
            Route::get('quick-view', 'OrderController@quick_view')->name('quick-view');
            Route::get('quick-view-cart-item', 'OrderController@quick_view_cart_item')->name('quick-view-cart-item');
            Route::get('export-orders/{file_type}/{status}/{type}', 'OrderController@export_orders')->name('export');

            Route::get('offline/payment/list/{status}', 'OrderDeskController@old')->name('offline_verification_list');

        });
        // Refund
        Route::group(['prefix' => 'refund', 'as' => 'refund.', 'middleware' => ['module:order']], function () {
            Route::get('settings', 'OrderController@refund_settings')->name('refund_settings');
            Route::get('refund_mode', 'OrderController@refund_mode')->name('refund_mode');
            Route::post('refund_reason', 'OrderController@refund_reason')->name('refund_reason');
            Route::get('/status/{id}/{status}', 'OrderController@reason_status')->name('reason_status');
            Route::put('reason_edit/', 'OrderController@reason_edit')->name('reason_edit');
            Route::delete('reason_delete/{id}', 'OrderController@reason_delete')->name('reason_delete');
            Route::put('order_refund_rejection/', 'OrderController@order_refund_rejection')->name('order_refund_rejection');
            Route::get('/{status}', 'OrderDeskController@old')->name('refund_attr');
        });



        Route::group(['prefix' => 'business-settings', 'as' => 'business-settings.', 'middleware' => ['module:settings']], function () {
            Route::get('business-setup/{tab?}', 'BusinessSettingsController@business_index')->name('business-setup');
            Route::get('react-setup', 'BusinessSettingsController@react_setup')->name('react-setup');
            Route::post('react-update', 'BusinessSettingsController@react_update')->name('react-update');
            Route::post('update-setup', 'BusinessSettingsController@business_setup')->name('update-setup');
            Route::post('update-landing-setup', 'BusinessSettingsController@landing_page_settings_update')->name('update-landing-setup');
            Route::delete('delete-custom-landing-page', 'BusinessSettingsController@delete_custom_landing_page')->name('delete-custom-landing-page');
            Route::post('update-dm', 'BusinessSettingsController@update_dm')->name('update-dm');
            Route::post('update-disbursement', 'BusinessSettingsController@update_disbursement')->name('update-disbursement');
            Route::post('update-websocket', 'BusinessSettingsController@update_websocket')->name('update-websocket');
            Route::post('update-store', 'BusinessSettingsController@update_store')->name('update-store');
            Route::post('update-order', 'BusinessSettingsController@update_order')->name('update-order');
            Route::post('update-priority', 'BusinessSettingsController@update_priority')->name('update-priority');
            Route::get('app-settings', 'BusinessSettingsController@app_settings')->name('app-settings');
            Route::POST('app-settings', 'BusinessSettingsController@update_app_settings');
            Route::get('pages/admin-landing-page-settings/{tab?}', 'BusinessSettingsController@admin_landing_page_settings')->name('admin-landing-page-settings');
            Route::POST('pages/admin-landing-page-settings/{tab}', 'BusinessSettingsController@update_admin_landing_page_settings');
            Route::get('promotional-status/{id}/{status}', 'BusinessSettingsController@promotional_status')->name('promotional-status');
            Route::get('pages/admin-landing-page-settings/promotional-section/edit/{id}', 'BusinessSettingsController@promotional_edit')->name('promotional-edit');
            Route::post('promotional-section/update/{id}', 'BusinessSettingsController@promotional_update')->name('promotional-update');
            Route::delete('banner/delete/{banner}', 'BusinessSettingsController@promotional_destroy')->name('promotional-delete');
            Route::get('feature-status/{id}/{status}', 'BusinessSettingsController@feature_status')->name('feature-status');
            Route::get('pages/admin-landing-page-settings/feature-list/edit/{id}', 'BusinessSettingsController@feature_edit')->name('feature-edit');
            Route::post('feature-section/update/{id}', 'BusinessSettingsController@feature_update')->name('feature-update');
            Route::delete('feature/delete/{feature}', 'BusinessSettingsController@feature_destroy')->name('feature-delete');
            Route::get('criteria-status/{id}/{status}', 'BusinessSettingsController@criteria_status')->name('criteria-status');
            Route::get('pages/admin-landing-page-settings/why-choose-us/criteria-list/edit/{id}', 'BusinessSettingsController@criteria_edit')->name('criteria-edit');
            Route::post('criteria-section/update/{id}', 'BusinessSettingsController@criteria_update')->name('criteria-update');
            Route::delete('admin/criteria/delete/{criteria}', 'BusinessSettingsController@criteria_destroy')->name('criteria-delete');
            Route::get('review-status/{id}/{status}', 'BusinessSettingsController@review_status')->name('review-status');
            Route::get('pages/admin-landing-page-settings/testimonials/review-list/edit/{id}', 'BusinessSettingsController@review_edit')->name('review-edit');
            Route::post('review-section/update/{id}', 'BusinessSettingsController@review_update')->name('review-update');
            Route::delete('review/delete/{review}', 'BusinessSettingsController@review_destroy')->name('review-delete');
            Route::get('pages/react-landing-page-settings/{tab?}', 'BusinessSettingsController@react_landing_page_settings')->name('react-landing-page-settings');
            Route::POST('pages/react-landing-page-settings/{tab?}',
                'BusinessSettingsController@update_react_landing_page_settings');
            Route::DELETE('react-landing-page-settings/{tab}/{key}', 'BusinessSettingsController@delete_react_landing_page_settings')->name('react-landing-page-settings-delete');
            Route::get('review-react-status/{id}/{status}', 'BusinessSettingsController@review_react_status')->name('review-react-status');
            Route::get('pages/react-landing-page-settings/testimonials/review-react-list/edit/{id}', 'BusinessSettingsController@review_react_edit')->name('review-react-edit');
            Route::post('review-react-section/update/{id}', 'BusinessSettingsController@review_react_update')->name('review-react-update');
            Route::delete('review-react/delete/{review}', 'BusinessSettingsController@review_react_destroy')->name('review-react-delete');
            Route::get('pages/flutter-landing-page-settings/{tab?}', 'BusinessSettingsController@flutter_landing_page_settings')->name('flutter-landing-page-settings');
            Route::POST('pages/flutter-landing-page-settings/{tab}', 'BusinessSettingsController@update_flutter_landing_page_settings');
            Route::get('flutter-criteria-status/{id}/{status}', 'BusinessSettingsController@flutter_criteria_status')->name('flutter-criteria-status');
            Route::get('pages/flutter-landing-page-settings/special-criteria/edit/{id}', 'BusinessSettingsController@flutter_criteria_edit')->name('flutter-criteria-edit');
            Route::post('flutter-criteria-section/update/{id}', 'BusinessSettingsController@flutter_criteria_update')->name('flutter-criteria-update');
            Route::delete('flutter/criteria/delete/{criteria}', 'BusinessSettingsController@flutter_criteria_destroy')->name('flutter-criteria-delete');
            Route::get('landing-page-settings/{tab?}', 'BusinessSettingsController@landing_page_settings')->name('landing-page-settings');
            Route::POST('landing-page-settings/{tab}', 'BusinessSettingsController@update_landing_page_settings');
            Route::DELETE('landing-page-settings/{tab}/{key}', 'BusinessSettingsController@delete_landing_page_settings')->name('landing-page-settings-delete');

            // Centerlize login
            Route::group(['prefix' => 'login-settings', 'as' => 'login-settings.'], function () {
                Route::get('login-setup', 'BusinessSettingsController@login_settings')->name('index');
                Route::post('login-setup/update', 'BusinessSettingsController@login_settings_update')->name('update');
            });

            Route::get('login-url-setup', 'BusinessSettingsController@login_url_page')->name('login_url_page');
            Route::post('login-url-setup/update', 'BusinessSettingsController@login_url_page_update')->name('login_url_update');

            Route::get('email-setup/{type}/{tab?}', 'BusinessSettingsController@email_index')->name('email-setup');
            Route::POST('email-setup/{type}/{tab?}', 'BusinessSettingsController@update_email_index');
            Route::get('email-status/{type}/{tab}/{status}', 'BusinessSettingsController@update_email_status')->name('email-status');

            Route::get('toggle-settings/{key}/{value}', 'BusinessSettingsController@toggle_settings')->name('toggle-settings');
            Route::get('site_direction', 'BusinessSettingsController@site_direction')->name('site_direction');


            Route::get('fcm-index', 'BusinessSettingsController@fcm_index')->name('fcm-index');
            Route::get('fcm-config', 'BusinessSettingsController@fcm_config')->name('fcm-config');
            Route::post('update-fcm', 'BusinessSettingsController@update_fcm')->name('update-fcm');

            Route::post('update-fcm-messages', 'BusinessSettingsController@update_fcm_messages')->name('update-fcm-messages');
            Route::post('update-fcm-messages-rental', 'BusinessSettingsController@update_fcm_messages_rental')->name('update-fcm-messages-rental');


            Route::get('pages/business-page/terms-and-conditions', 'BusinessSettingsController@terms_and_conditions')->name('terms-and-conditions');
            Route::post('pages/business-page/terms-and-conditions', 'BusinessSettingsController@terms_and_conditions_update');

            Route::get('pages/business-page/privacy-policy', 'BusinessSettingsController@privacy_policy')->name('privacy-policy');
            Route::post('pages/business-page/privacy-policy', 'BusinessSettingsController@privacy_policy_update');

            Route::get('pages/business-page/about-us', 'BusinessSettingsController@about_us')->name('about-us');
            Route::post('pages/business-page/about-us', 'BusinessSettingsController@about_us_update');

            Route::get('pages/business-page/refund', 'BusinessSettingsController@refund_policy')->name('refund');
            Route::post('pages/business-page/refund', 'BusinessSettingsController@refund_update');
            Route::get('pages/refund-policy/{status}', 'BusinessSettingsController@refund_policy_status')->name('refund-policy-status');

            Route::get('pages/business-page/cancelation', 'BusinessSettingsController@cancellation_policy')->name('cancelation');
            Route::post('pages/business-page/cancelation', 'BusinessSettingsController@cancellation_policy_update');
            Route::get('pages/cancellation-policy/{status}', 'BusinessSettingsController@cancellation_policy_status')->name('cancellation-policy-status');

            Route::get('pages/business-page/shipping-policy', 'BusinessSettingsController@shipping_policy')->name('shipping-policy');
            Route::post('pages/business-page/shipping-policy', 'BusinessSettingsController@shipping_policy_update');
            Route::get('pages/shipping-policy/{status}', 'BusinessSettingsController@shipping_policy_status')->name('shipping-policy-status');
            // Social media
            Route::get('social-media/fetch', 'SocialMediaController@fetch')->name('social-media.fetch');
            Route::get('social-media/status-update', 'SocialMediaController@social_media_status_update')->name('social-media.status-update');
            Route::resource('pages/social-media', 'SocialMediaController');


            Route::get('notification-setup', 'BusinessSettingsController@notification_setup')->name('notification_setup');
            Route::get('notification-status-change/{key}/{user_type}/{type}', 'BusinessSettingsController@notification_status_change')->name('notification_status_change');



            // QR codes for our links, drawn in the browser; no external generator.
            Route::get('qr-code', 'QrCodeController@index')->name('qr-code');
            Route::group(['prefix' => 'qr-code/tracked', 'as' => 'qr-code.'], function () {
                Route::get('/', 'QrCodeController@tracked')->name('tracked');
                Route::post('/', 'QrCodeController@store')->name('store');
                Route::get('{qrCode}', 'QrCodeController@show')->name('show')->whereNumber('qrCode');
                Route::put('{qrCode}', 'QrCodeController@update')->name('update')->whereNumber('qrCode');
                Route::post('{qrCode}/toggle', 'QrCodeController@toggle')->name('toggle')->whereNumber('qrCode');
                Route::delete('{qrCode}', 'QrCodeController@destroy')->name('destroy')->whereNumber('qrCode');
            });

            Route::group(['prefix' => 'file-manager', 'as' => 'file-manager.'], function () {
                Route::get('/download/{file_name}/{storage?}', 'FileManagerController@download')->name('download');
                Route::get('/index/{folder_path?}/{storage?}', 'FileManagerController@index')->name('index');
                Route::post('/image-upload', 'FileManagerController@upload')->name('image-upload');
                Route::delete('/delete/{file_path}', 'FileManagerController@destroy')->name('destroy');
            });

            // Route::group(['prefix' => 'external-system', 'as' => 'external-system.'], function () {
            //     Route::get('drivemond-configuration', 'ExternalConfigurationController@index')->name('drivemond-configuration');
            //     Route::post('update-drivemond-configuration', 'ExternalConfigurationController@updateDrivemondConfiguration')->name('update-drivemond-configuration');
            // });
            Route::group(['prefix' => 'third-party', 'as' => 'third-party.'], function () {
                Route::get('sms-module', 'SMSModuleController@sms_index')->name('sms-module');
                Route::post('sms-module-update/{sms_module}', 'SMSModuleController@sms_update')->name('sms-module-update');
                Route::get('payment-method', 'BusinessSettingsController@payment_index')->name('payment-method');
                // Route::post('payment-method-update/{payment_method}', 'BusinessSettingsController@payment_update')->name('payment-method-update');
                Route::post('payment-method-update', 'BusinessSettingsController@payment_config_update')->name('payment-method-update');
                Route::get('config-setup', 'BusinessSettingsController@config_setup')->name('config-setup');
                Route::post('config-update', 'BusinessSettingsController@config_update')->name('config-update');
                Route::get('mail-config', 'BusinessSettingsController@mail_index')->name('mail-config');
                Route::get('test-mail', 'BusinessSettingsController@test_mail')->name('test');
                Route::post('mail-config', 'BusinessSettingsController@mail_config');
                Route::post('mail-config-status', 'BusinessSettingsController@mail_config_status')->name('mail-config-status');
                Route::get('send-mail', 'BusinessSettingsController@send_mail')->name('mail.send');
                // social media login
                Route::group(['prefix' => 'social-login', 'as' => 'social-login.'], function () {
                    Route::get('view', 'BusinessSettingsController@viewSocialLogin')->name('view');
                    Route::post('update/{service}', 'BusinessSettingsController@updateSocialLogin')->name('update');
                });
                //recaptcha
                Route::get('recaptcha', 'BusinessSettingsController@recaptcha_index')->name('recaptcha_index');
                Route::post('recaptcha-update', 'BusinessSettingsController@recaptcha_update')->name('recaptcha_update');
                //firebase-otp
                Route::get('firebase-otp', 'BusinessSettingsController@firebase_otp_index')->name('firebase_otp_index');
                Route::post('firebase-otp-update', 'BusinessSettingsController@firebase_otp_update')->name('firebase_otp_update');
                //meta conversions api
                Route::get('meta-capi', 'BusinessSettingsController@meta_capi_index')->name('meta_capi_index');
                Route::post('meta-capi-update', 'BusinessSettingsController@meta_capi_update')->name('meta_capi_update');
                //file_system
                Route::get('storage-connection', 'BusinessSettingsController@storage_connection_index')->name('storage_connection_index');
                Route::post('storage-connection-update/{name}', 'BusinessSettingsController@storage_connection_update')->name('storage_connection_update');
            });
            // Offline payment Methods
            Route::get('/offline-payment', 'OfflinePaymentMethodController@index')->name('offline');
            Route::get('/offline-payment/new', 'OfflinePaymentMethodController@create')->name('offline.new');
            Route::post('/offline-payment/store', 'OfflinePaymentMethodController@store')->name('offline.store');
            Route::get('/offline-payment/edit/{id}', 'OfflinePaymentMethodController@edit')->name('offline.edit');
            Route::post('/offline-payment/update', 'OfflinePaymentMethodController@update')->name('offline.update');
            Route::post('/offline-payment/delete', 'OfflinePaymentMethodController@delete')->name('offline.delete');
            Route::get('/offline-payment/status/{id}', 'OfflinePaymentMethodController@status')->name('offline.status');



            //db clean
            Route::get('db-index', 'DatabaseSettingController@db_index')->name('db-index');
            Route::post('db-clean', 'DatabaseSettingController@clean_db')->name('clean-db');

            Route::group(['prefix' => 'language', 'as' => 'language.'], function () {
                Route::get('', 'LanguageController@index')->name('index');
                Route::post('add-new', 'LanguageController@store')->name('add-new');
                Route::get('update-status', 'LanguageController@update_status')->name('update-status');
                Route::get('update-default-status', 'LanguageController@update_default_status')->name('update-default-status');
                Route::post('update', 'LanguageController@update')->name('update');
                Route::get('translate/{lang}', 'LanguageController@translate')->name('translate');
                Route::post('translate-submit/{lang}', 'LanguageController@translate_submit')->name('translate-submit');
                Route::post('remove-key/{lang}', 'LanguageController@translate_key_remove')->name('remove-key');
                Route::get('delete/{lang}', 'LanguageController@delete')->name('delete');
                Route::any('auto-translate/{lang}', 'LanguageController@auto_translate')->name('auto-translate');
                Route::get('auto-translate-all/{lang}', 'LanguageController@auto_translate_all')->name('auto_translate_all');

            });

            Route::get('order-cancel-reasons/status/{id}/{status}', 'OrderCancelReasonController@status')->name('order-cancel-reasons.status');
            Route::post('order-cancel-reasons/store', 'OrderCancelReasonController@store')->name('order-cancel-reasons.store');
            Route::put('order-cancel-reasons/update', 'OrderCancelReasonController@update')->name('order-cancel-reasons.update');
            Route::delete('order-cancel-reasons/destroy/{id}', 'OrderCancelReasonController@destroy')->name('order-cancel-reasons.destroy');

            Route::post('automated-message/store', 'AutomatedMessageController@store')->name('automated_message.store');
            Route::put('automated-message/update', 'AutomatedMessageController@update')->name('automated_message.update');
            Route::get('automated-message/status/{id}/{status}', 'AutomatedMessageController@status')->name('automated_message.status');
            Route::delete('automated-message/destroy/{id}', 'AutomatedMessageController@destroy')->name('automated_message.destroy');

        });

        // The customer tab of the business settings saves here.
        Route::post('customer/update-settings', 'CustomerController@update_settings')->name('customer.update-settings')->middleware('module:customer_management');
        //Pos system
        Route::group(['prefix' => 'pos', 'as' => 'pos.'], function () {
            Route::post('variant_price', 'POSController@variant_price')->name('variant_price');
            Route::group(['middleware' => ['module:pos']], function () {
                Route::get('/', 'POSController@index')->name('index');
                Route::get('quick-view', 'POSController@quick_view')->name('quick-view');
                Route::post('item-stock-view', 'POSController@item_stock_view')->name('item_stock_view');
                Route::post('item-stock-view-update', 'POSController@item_stock_view_update')->name('item_stock_view_update');
                Route::get('quick-view-cart-item', 'POSController@quick_view_card_item')->name('quick-view-cart-item');
                Route::post('add-to-cart', 'POSController@addToCart')->name('add-to-cart');
                Route::post('remove-from-cart', 'POSController@removeFromCart')->name('remove-from-cart');
                Route::post('cart-items', 'POSController@cart_items')->name('cart_items');
                Route::post('single-items', 'POSController@single_items')->name('single_items');
                Route::post('update-quantity', 'POSController@updateQuantity')->name('updateQuantity');
                Route::post('empty-cart', 'POSController@emptyCart')->name('emptyCart');
                Route::post('tax', 'POSController@update_tax')->name('tax');
                Route::post('discount', 'POSController@update_discount')->name('discount');
                Route::get('customers', 'POSController@get_customers')->name('customers');
                Route::post('order', 'POSController@place_order')->name('order');
                Route::get('invoice/{id}', 'POSController@generate_invoice');
                Route::post('customer-store', 'POSController@customer_store')->name('customer-store');
                Route::post('add-delivery-address', 'POSController@addDeliveryInfo')->name('add-delivery-address');
                Route::get('data', 'POSController@extra_charge')->name('extra_charge');
                Route::get('get-user-data', 'POSController@getUserData')->name('getUserData');
            });
        });


        Route::group(['prefix' => 'report', 'as' => 'report.', 'middleware' => ['module:report']], function () {
            Route::post('set-date', 'ReportController@set_date')->name('set-date');
            Route::get('generate-statement/{id}', 'ReportController@generate_statement')->name('generate-statement');
        });



        Route::group(['prefix' => 'file-manager', 'as' => 'file-manager.'], function () {
            Route::get('/download/{file_name}/{storage?}', 'FileManagerController@download')->name('download');
            Route::get('/index/{folder_path?}//{storage?}', 'FileManagerController@index')->name('index');
            Route::post('/image-upload', 'FileManagerController@upload')->name('image-upload');
            Route::delete('/delete/{file_path}', 'FileManagerController@destroy')->name('destroy');
        });

        // social media login
        Route::group(['prefix' => 'social-login', 'as' => 'social-login.', 'middleware' => ['module:business_settings']], function () {
            Route::get('view', 'BusinessSettingsController@viewSocialLogin')->name('view');
            Route::post('update/{service}', 'BusinessSettingsController@updateSocialLogin')->name('update');
        });
        Route::group(['prefix' => 'apple-login', 'as' => 'apple-login.'], function () {
            Route::post('update/{service}', 'BusinessSettingsController@updateAppleLogin')->name('update');
        });

        Route::group(['prefix' => 'dispatch', 'as' => 'dispatch.'], function () {
            Route::get('/', 'OrderDeskController@old')->name('dashboard');
            Route::group(['middleware' => ['module:order']], function () {
                Route::get('list/{module?}/{status?}', 'OrderDeskController@old')->name('list');
                Route::get('parcel/list/{module?}/{status?}', 'ParcelController@parcel_dispatch_list')->name('parcel.list');
                Route::get('order/details/{id}', 'OrderController@details')->name('order.details');
                Route::get('order/generate-invoice/{id}', 'OrderController@generate_invoice')->name('order.generate-invoice');
            });
        });

        Route::group(['prefix' => 'transactions', 'as' => 'transactions.'], function () {
            Route::get('order/details/{id}', 'OrderController@details')->name('order.details');
            Route::get('parcel/order/details/{id}', 'ParcelController@order_details')->name('parcel.order.details');
            Route::get('order/generate-invoice/{id}', 'OrderController@generate_invoice')->name('order.generate-invoice');
            Route::group(['prefix' => 'report', 'as' => 'report.', 'middleware' => ['module:report']], function () {
                Route::post('set-date', 'ReportController@set_date')->name('set-date');
            });

            // The store page before AD-5 still takes cash in here.
        });
    });
});
