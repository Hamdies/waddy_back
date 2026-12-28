<?php

namespace App\Support;

use App\CentralLogics\Helpers;
use App\Models\AdminRole;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * Who may open which admin address. Most routes carry their own `module:`
 * permission; every other one is listed here, and AdminMiddleware asks for each
 * request. A route that is in neither place opens for the main admin only, so
 * forgetting a new page shuts it instead of leaving it open to every employee.
 */
class AdminAccess
{
    /** Open to everybody who signed in. */
    private const ANYONE = '*';

    /**
     * Route name => the permissions of which one is enough. The first match counts.
     * The words are the boxes of the role form.
     */
    private const RULES = [
        // Their own account, the frame, and small helpers that give names only.
        'admin.lang' => self::ANYONE,
        'admin.settings' => self::ANYONE,
        'admin.settings.update' => self::ANYONE,
        'admin.settings-password' => self::ANYONE,
        'admin.dashboard' => self::ANYONE,
        'admin.dashboard-stats.*' => self::ANYONE,
        'admin.get-store-data' => self::ANYONE,
        'admin.frame.*' => self::ANYONE, // each part checks its own permission
        'admin.store.get-stores' => self::ANYONE,
        'admin.store.get_addons' => self::ANYONE,
        'admin.category.get-all' => self::ANYONE,
        'admin.brand.get-all' => self::ANYONE,
        'admin.common-condition.get-all' => self::ANYONE,
        'admin.business-settings.module.show' => self::ANYONE,

        // The newer panel. Its lists and records check their own permission.
        'admin.panel.race*' => ['spots'],
        'admin.panel.jobs' => ['spots'],
        'admin.panel.*' => self::ANYONE,

        // Spots and pets.
        'admin.places.*' => ['spots'],
        'admin.vet-clinic.*' => ['store'],

        // Catalogue and offers.
        'admin.item.variant-price' => ['item', 'order', 'pos'],
        'admin.pos.variant_price' => ['pos', 'item', 'order'],
        'admin.flash-sale.*' => ['campaign'],
        'admin.cuisine.*' => ['category'],
        'admin.brand.*' => ['item'],
        'admin.common-condition.*' => ['item'],

        // Stores.
        'admin.get_all_stores' => ['store'],
        'admin.store.store-filter' => ['store'],
        'admin.store.message-*' => ['store', 'customer_management'],
        'admin.store.get-stores-data' => ['store'],
        'admin.store.get-providers' => ['provider'],
        'admin.store.get-account-data' => ['collect_cash', 'store'],
        'admin.store.get-store-ratings' => ['advertisement', 'store'],

        // Customers, riders and messages.
        'admin.message.*' => ['customer_management'],
        'admin.home.riders' => ['order'],
        'admin.home.papers' => ['store'],
        'admin.customer.select-list' => ['customer_management', 'report', 'order', 'coupon'],
        'admin.users.customer.select-list' => ['customer_management', 'report', 'order', 'coupon'],
        'admin.users.dashboard' => ['customer_management', 'deliveryman', 'employee'],
        'admin.users.delivery-man.get-deliverymen' => ['deliveryman', 'collect_cash', 'provide_dm_earning', 'report'],
        'admin.users.delivery-man.get-account-data' => ['deliveryman', 'collect_cash', 'provide_dm_earning'],

        // Orders.
        'admin.order.*' => ['order'],
        // Finance reads an order from its reports; what changes one needs the order permission.
        'admin.orders.show' => ['order', 'report'],
        'admin.orders.receipt' => ['order', 'report'],
        'admin.orders.*' => ['order'],
        'admin.dispatch.dashboard' => ['order'],

        // Money.
        'admin.transactions.order.*' => ['order', 'report'],
        'admin.transactions.parcel.order.details' => ['parcel', 'order', 'report'],
        'admin.transactions.customer.view' => ['customer_management', 'report'],
        'admin.transactions.item.view' => ['item', 'report'],
        'admin.transactions.store.view' => ['store'],
        'admin.money.payouts.give' => ['provide_dm_earning'],
        'admin.money.payouts.sent' => ['account', 'disbursement'],
        'admin.money.payouts.decide' => ['withdraw_list', 'account', 'disbursement'],
        'admin.money.payouts*' => ['withdraw_list', 'provide_dm_earning', 'account', 'disbursement'],
        'admin.money.cash*' => ['collect_cash'],
        'admin.money.methods*' => ['settings'],
        'admin.money.reports' => ['report'],
        'admin.money.taxes' => ['report'],
        'admin.moved.*' => self::ANYONE, // they only lead on

        // Settings.
        'admin.maintenance-mode' => ['settings'],
        'admin.ramadan-mode' => ['settings'],
        'admin.landing-page' => ['settings'],
        'admin.remove_image' => ['settings'],
        'admin.system_currency' => ['settings'],
        'admin.apple-login.*' => ['settings', 'business_settings'],
        'admin.file-manager.download' => ['settings', 'order'],
        'admin.file-manager.*' => ['settings'],
        'taxvat.*' => ['settings'],
    ];

    /** Addresses that change something although they are opened with GET. */
    private const CHANGES = [
        '*status*', '*.featured', '*.toggle-*', '*.priority', '*.application', '*.earning',
        'admin.maintenance-mode', 'admin.ramadan-mode', 'admin.landing-page',
        'admin.item.remove-image', 'admin.item.approved', 'admin.item.deny',
        'admin.campaign.remove-store', 'admin.campaign.store_confirmation', 'admin.flash-sale.publish',
        'admin.store.recommended_store_add', 'admin.store.shuffle_recommended_store', 'admin.store.remove-schedule',
        'admin.order.offline_payment', 'admin.order.add-delivery-man', 'admin.order.remove-proof-image', 'admin.order.update',
        'admin.refund.refund_mode', 'admin.business-settings.language.delete', 'admin.business-settings.language.auto*translate*',
        'admin.advertisement.paidStatus', 'admin.advertisement.updateDate', 'admin.business-settings.subscriptionackage.trialStatus',
        'admin.business-settings.zone.digital-payment', 'admin.business-settings.zone.cash-on-delivery', 'admin.business-settings.zone.offline-payment',
        'admin.places.regenerate-redeem-token', 'taxvat.systemTaxVatVendorStatus',
    ];

    /** Names that match above but only read. */
    private const READS = ['admin.report.*', 'admin.transactions.report.*'];

    public static function allows(Route $route): bool
    {
        $needs = self::needs($route);

        return $needs === null || self::holds($needs);
    }

    /** May the signed-in admin open this page? For menus and links. */
    public static function can(string $name): bool
    {
        $route = app('router')->getRoutes()->getByName($name);
        if (!$route || !self::allows($route)) {
            return false;
        }
        foreach (self::own($route) as $module) {
            if (!Helpers::module_permission_check($module)) {
                return false;
            }
        }

        return true;
    }

    /** The first of these pages the signed-in admin may open. */
    public static function first(array $names): ?string
    {
        foreach ($names as $name) {
            if (self::can($name)) {
                return $name;
            }
        }

        return null;
    }

    /** Null when everybody may, an empty list for the main admin only. */
    public static function needs(Route $route): ?array
    {
        if (self::own($route)) {
            return null; // ModulePermissionMiddleware checks it.
        }
        foreach (self::RULES as $pattern => $permissions) {
            if (Str::is($pattern, (string) $route->getName())) {
                return $permissions === self::ANYONE ? null : $permissions;
            }
        }

        return [];
    }

    /** A page that is not on the lists above: nobody decided yet who may open it. */
    public static function isUndecided(Route $route): bool
    {
        return self::needs($route) === [];
    }

    public static function changes(Route $route): bool
    {
        $name = (string) $route->getName();

        return in_array('GET', $route->methods(), true) && Str::is(self::CHANGES, $name) && !Str::is(self::READS, $name);
    }

    /**
     * Did this request come from a click in our own pages? A link in a mail, another
     * site, a picture address or the browser loading ahead must not change anything.
     */
    public static function isOwnClick(Request $request): bool
    {
        if (Str::contains(strtolower($request->header('Sec-Purpose', '') . $request->header('Purpose', '')), 'prefetch')) {
            return false;
        }
        $site = $request->header('Sec-Fetch-Site');
        if ($site === null) { // Old browsers do not send it.
            return parse_url((string) $request->header('referer'), PHP_URL_HOST) === $request->getHost();
        }

        return $site === 'same-origin' && in_array($request->header('Sec-Fetch-Dest', 'empty'), ['empty', 'document'], true);
    }

    /** Nobody hands out rights they do not have, and only the main admin's own hand touches the main admin. */
    public static function mayGiveRole($roleId): bool
    {
        if ((int) $roleId === 1) {
            return false;
        }
        $admin = auth('admin')->user();
        if ($admin->role_id == 1) {
            return true;
        }
        $modules = fn ($role) => (array) json_decode($role?->modules ?? '', true);

        return !array_diff($modules(AdminRole::withoutGlobalScopes()->find($roleId)), $modules($admin->role));
    }

    private static function holds(array $permissions): bool
    {
        if (auth('admin')->user()?->role_id == 1) {
            return true;
        }
        foreach ($permissions as $permission) {
            if (Helpers::module_permission_check($permission)) {
                return true;
            }
        }

        return false;
    }

    /** The `module:` permissions the route carries itself. */
    private static function own(Route $route): array
    {
        $carried = array_filter((array) $route->middleware(), fn ($m) => is_string($m) && str_starts_with($m, 'module:'));

        return array_map(fn ($m) => substr($m, 7), array_values(array_diff($carried, $route->excludedMiddleware())));
    }
}
