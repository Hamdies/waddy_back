<?php

namespace App\Support;

use App\CentralLogics\Helpers;
use App\Models\Store;
use App\Services\StoreHours;
use App\Services\StoreSettings;

/**
 * The new dashboard's menu: six entries, each holding the pages the signed-in
 * person may open. Pages of features the store does not have are left out.
 * Texts are in lang/{locale}/panel.php.
 */
class VendorMenu
{
    /** Entries that open with a list of their pages instead of the first one. */
    public const SECTIONS = ['store'];

    /** @return array<string, array{key: string, url: string, active: bool, pages: array}> */
    public static function entries(Store $store): array
    {
        $entries = ['home' => ['key' => 'home', 'url' => route('vendor.dashboard'), 'active' => request()->routeIs('vendor.dashboard'), 'pages' => []]];
        $here = array_search(true, array_map(fn ($routes) => request()->routeIs(...$routes), self::ROUTES), true);
        foreach (self::pages($store) as $key => $pages) {
            $pages = array_values(array_filter($pages));
            if ($pages) {
                $entries[$key] = [
                    'key' => $key,
                    'url' => in_array($key, self::SECTIONS, true) ? route('vendor.section', $key) : $pages[0]['url'],
                    'active' => $key === $here || (request()->routeIs('vendor.section') && request()->route('section') === $key),
                    'pages' => $pages,
                ];
            }
        }

        return $entries;
    }

    /** The addresses that belong to each entry, so it stays marked on edit and detail pages too. The first that fits counts. */
    private const ROUTES = [
        'grow' => ['vendor.offer.*', 'vendor.item.flash_sale', 'vendor.coupon.*', 'vendor.banner.*', 'vendor.campaign.*', 'vendor.advertisement.*', 'vendor.reviews'],
        'orders' => ['vendor.order.*', 'vendor.pos.*'],
        'products' => ['vendor.item.*', 'vendor.category.*', 'vendor.addon.*'],
        'money' => ['vendor.wallet.*', 'vendor.wallet-method.*', 'vendor.report.*'],
        'store' => ['vendor.business-settings.*', 'vendor.shop.*', 'vendor.delivery-man.*', 'vendor.custom-role.*', 'vendor.employee.*', 'vendor.subscriptionackage.*', 'vendor.profile.*'],
    ];

    private static function pages(Store $store): array
    {
        $can = fn (string $module) => (bool) Helpers::employee_module_permission_check($module);
        $page = fn (bool $show, string $key, string $route, array $with = []) => $show ? self::page($key, $route, $with) : null;
        $type = $store->module?->module_type;

        $orders = $can('order');
        $items = $can('item');
        $upload = $items && $store->item_section;

        return [
            'orders' => [
                $page($orders, 'orders_live', 'vendor.order.board'),
                $page($orders, 'orders_scheduled', 'vendor.order.list', ['status' => 'scheduled']),
                $page($orders, 'orders_history', 'vendor.order.list', ['status' => 'all']),
                $page($can('pos'), 'pos', 'vendor.pos.index'),
            ],
            'products' => [
                $page($items, 'items', 'vendor.item.list'),
                $page($items, 'item_add', 'vendor.item.list', ['add' => 1]),
                $page($items && config("module.$type.stock"), 'stock_count', 'vendor.item.stock-count'),
                $page($can('category'), 'categories', 'vendor.category.add'),
                $page($can('category'), 'sub_categories', 'vendor.category.add-sub-category'),
                $page($can('addon'), 'addons', 'vendor.addon.add-new'),
                $page($upload, 'upload', 'vendor.item.bulk-import'),
                $page($upload, 'export', 'vendor.item.bulk-export-index'),
                $page($items && Helpers::get_mail_status('product_gallery'), 'gallery', 'vendor.item.product_gallery'),
                $page($items && Helpers::get_mail_status('product_approval'), 'items_pending', 'vendor.item.pending_item_list'),
            ],
            'grow' => [
                $page($can('campaign'), 'offers', 'vendor.offer.index'),
                $page($can('coupon'), 'coupons', 'vendor.coupon.add-new'),
                $page($items && in_array($type, ['grocery', 'ecommerce'], true), 'flash_sales', 'vendor.item.flash_sale'),
                $page($can('banner'), 'banners', 'vendor.banner.list'),
                $page($can('campaign'), 'campaigns', 'vendor.campaign.list'),
                $page($can('advertisement_list'), 'ads', 'vendor.advertisement.index'),
                $page($can('reviews'), 'reviews', 'vendor.reviews'),
            ],
            'money' => [
                $page($can('wallet'), 'wallet', 'vendor.wallet.index'),
                $page($can('report'), 'sales', 'vendor.report.sales'),
                $page($can('report'), 'insights', 'vendor.report.insights'),
                $page($can('disbursement_report'), 'payouts', 'vendor.report.disbursement-report'),
                $page($can('expense_report'), 'expenses', 'vendor.report.expense-report'),
                $page($can('vat_report'), 'tax', 'vendor.report.vendorTax'),
                $page($can('wallet_method'), 'payout_method', 'vendor.wallet-method.index'),
            ],
            'store' => [
                $page($can('store_setup'), 'settings', 'vendor.business-settings.store-setup'),
                $page($can('store_setup') && StoreHours::has($store), 'hours', 'vendor.business-settings.hours'),
                $page($can('my_shop'), 'shop', 'vendor.shop.view'),
                $page($can('notification_setup'), 'notifications', 'vendor.business-settings.notification-setup'),
                $page($can('employee'), 'team', 'vendor.employee.list'),
                $page($can('role'), 'roles', 'vendor.custom-role.create'),
                $page($can('deliveryman_list'), 'riders', 'vendor.delivery-man.list'),
                $page($can('deliveryman'), 'rider_add', 'vendor.delivery-man.add'),
                $page($can('business_plan') && self::hasPlans($store), 'plan', 'vendor.subscriptionackage.subscriberDetail'),
                // Single settings, found by name in the search window.
                ...array_map(fn ($key) => $page($can('store_setup'), $key, 'vendor.business-settings.store-setup', ['#' => $key]), $can('store_setup') ? StoreSettings::shown($store) : []),
                $page($can('store_setup'), 'holidays', StoreHours::has($store) ? 'vendor.business-settings.hours' : 'vendor.business-settings.store-setup', ['#' => 'holidays']),
                $page($can('my_shop'), 'announcement', 'vendor.shop.view', ['#' => 'announcement']),
                $page($can('my_shop'), 'link_preview', 'vendor.shop.view', ['#' => 'link_preview']),
                $page($can('profile'), 'password', 'vendor.profile.view', ['#' => 'password']),
            ],
        ];
    }

    /** The history has a page per status, and the page of one order belongs to it. */
    private static function inHistory(): bool
    {
        return request()->routeIs('vendor.order.details') || (request()->routeIs('vendor.order.list') && request()->route('status') !== 'scheduled');
    }

    private static function page(string $key, string $route, array $with): array
    {
        $place = $with['#'] ?? null;
        unset($with['#']);
        $url = route($route, $with) . ($place ? "#$place" : '');

        // Windows and single settings are found by search; they have no tab of their own.
        $tab = !$place && !in_array($key, ['item_add', 'rider_add'], true);

        return ['key' => $key, 'url' => $url, 'tab' => $tab, 'active' => $tab && ($key === 'orders_history' ? self::inHistory() : request()->url() === strtok($url, '?'))];
    }

    /** Plans are a page only where the platform sells them or the store has one. */
    public static function hasPlans(Store $store): bool
    {
        return !in_array($store->store_business_model, ['none', 'commission'], true)
            || (string) Helpers::get_business_settings('subscription_business_model', false) === '1';
    }
}
