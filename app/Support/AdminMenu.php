<?php

namespace App\Support;

use App\CentralLogics\Helpers;
use App\Models\Module;
use App\Services\AdminPanel\Panel;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The admin's one menu: eight entries, each with tabs, each tab with its pages.
 * Only what the signed-in person may open is there. Parcel, pharmacy, rental
 * and the website builder are not used by Waddy, so their pages are left out.
 * Texts are in lang/{locale}/admin.php.
 */
class AdminMenu
{
    /** The kinds of store Waddy has. */
    private const FOOD = ['food'];
    private const GROCERY = ['grocery'];
    private const BOTH = ['food', 'grocery'];

    /**
     * Entry => tab => pages. A page is: its name, its route, the route's values, the kinds of store
     * it works in, the business setting that turns the feature on. `panel:x` is a section of the panel, which shows all kinds together. A page
     * with kinds shows one of them at a time, so the frame offers the choice above it.
     * A name that starts with ~ is found by search only: the page before it leads there.
     */
    /** What else a page is searched by, in both languages: the settings that are on it. */
    public const WORDS = [
        'business' => 'commission currency logo company country address time zone maintenance ramadan free delivery extra charge tax عمولة العمولة عملة العملة شعار الشركة العنوان التوقيت صيانة رمضان توصيل مجاني',
        'set_order' => 'cancel cancellation reasons scheduled handover code prescription إلغاء أسباب الإلغاء مجدول كود التسليم',
        'set_store' => 'approval registration gallery reviews reply موافقة تسجيل المتاجر الرد',
        'set_customer' => 'wallet loyalty points referral guest checkout محفظة نقاط الولاء دعوة ضيف',
        'set_rider' => 'tips dispatch cash limit employee freelance إكرامية توزيع حد النقدية موظف',
        'set_payouts' => 'disbursement automatic minimum تحويل تلقائي حد أدنى',
        'zones_fees' => 'delivery fee price سعر رسوم التوصيل',
        'zones' => 'area polygon delivery fee منطقة',
        'payment_cards' => 'card gateway paymob cash on delivery بطاقة دفع عند الاستلام',
        'app_versions' => 'update version android ios تحديث إصدار',
        'team' => 'employee staff موظف موظفين',
        'roles' => 'permission صلاحيات',
        'payouts_all' => 'withdraw withdrawal سحب',
        'cash' => 'collect cash in hand تحصيل نقدية',
        'push' => 'notification إشعار إشعارات',
        'riders_all' => 'courier driver delivery man سائق',
        'stores_all' => 'restaurant vendor merchant مطعم مطاعم',
        'products_all' => 'item menu meal صنف أصناف',
    ];

    private const PAGES = [
        'home' => [
            'today' => [
                ['today', 'panel:home'],
                ['numbers_kind', 'admin.dashboard', [], self::BOTH],
            ],
        ],
        'orders' => [
            'live' => [
                ['map', 'admin.panel.live'],
                ['no_rider', 'admin.dispatch.list', ['module' => '{module}', 'status' => 'searching_for_deliverymen'], self::BOTH],
                ['with_rider', 'admin.dispatch.list', ['module' => '{module}', 'status' => 'on_going'], self::BOTH],
                ['~dispatch', 'admin.dispatch.dashboard'],
            ],
            'history' => [
                ['orders_all', 'panel:orders'],
                ['orders_kind', 'admin.order.list', ['status' => 'all'], self::BOTH],
                ['orders_new', 'admin.order.list', ['status' => 'pending'], self::BOTH],
                ['orders_accepted', 'admin.order.list', ['status' => 'accepted'], self::BOTH],
                ['orders_preparing', 'admin.order.list', ['status' => 'processing'], self::BOTH],
                ['orders_way', 'admin.order.list', ['status' => 'item_on_the_way'], self::BOTH],
                ['orders_delivered', 'admin.order.list', ['status' => 'delivered'], self::BOTH],
                ['orders_canceled', 'admin.order.list', ['status' => 'canceled'], self::BOTH],
                ['orders_failed', 'admin.order.list', ['status' => 'failed'], self::BOTH],
                ['orders_refunded', 'admin.order.list', ['status' => 'refunded'], self::BOTH],
                ['orders_scheduled', 'admin.order.list', ['status' => 'scheduled'], self::BOTH],
            ],
            'refunds' => [['refunds', 'admin.refund.refund_attr', ['status' => 'requested'], self::BOTH]],
            'transfers' => [['transfers', 'admin.order.offline_verification_list', ['status' => 'all'], self::BOTH, 'offline_payment_status']],
            'order_add' => [['order_add', 'admin.pos.index', [], self::BOTH]],
        ],
        'stores' => [
            'stores' => [
                ['stores_all', 'panel:merchants'],
                ['stores_kind', 'admin.store.list', [], self::BOTH],
                ['store_add', 'admin.store.add', [], self::BOTH],
                ['recommended', 'admin.store.recommended_store', [], self::BOTH],
                ['vets', 'admin.vet-clinic.index'],
                ['stores_upload', 'admin.store.bulk-import', [], self::BOTH],
                ['stores_download', 'admin.store.bulk-export-index', [], self::BOTH],
            ],
            'applications' => [
                ['applications_new', 'admin.store.pending-requests', [], self::BOTH],
                ['applications_refused', 'admin.store.deny-requests', [], self::BOTH],
            ],
            'papers' => [['papers', 'panel:verification']],
            'plans' => [
                ['plans', 'admin.business-settings.subscriptionackage.index'],
                ['subscribers', 'admin.business-settings.subscriptionackage.subscriberList'],
                ['plan_settings', 'admin.business-settings.subscriptionackage.settings'],
            ],
        ],
        'products' => [
            'products' => [
                ['products_all', 'panel:products'],
                ['products_kind', 'admin.item.list', [], self::BOTH],
                ['product_add', 'admin.item.add-new', [], self::BOTH],
                ['low_stock', 'admin.report.stock-report', [], self::GROCERY],
                ['gallery', 'admin.item.product_gallery', [], self::BOTH, 'product_gallery'],
            ],
            'approvals' => [['approvals', 'admin.item.approval_list', [], self::BOTH, 'product_approval']],
            'categories' => [
                ['categories', 'admin.category.add', ['position' => 0], self::BOTH],
                ['sub_categories', 'admin.category.add', ['position' => 1], self::BOTH],
                ['store_types', 'admin.cuisine.index', [], self::BOTH],
                ['addons', 'admin.addon.add-new', [], self::FOOD],
                ['addon_categories', 'admin.addon.addon-category', [], self::FOOD],
            ],
            'units' => [
                ['units', 'admin.unit.index', [], self::GROCERY],
                ['attributes', 'admin.attribute.add-new'],
            ],
            'catalogue' => [['catalogue', 'admin.item.catalog.index', [], self::GROCERY]],
            'files' => [
                ['feeds', 'admin.item.feeds.index', [], self::GROCERY],
                ['products_upload', 'admin.item.bulk-import', [], self::BOTH],
                ['products_download', 'admin.item.bulk-export-index', [], self::BOTH],
                ['categories_upload', 'admin.category.bulk-import', [], self::BOTH],
                ['categories_download', 'admin.category.bulk-export-index', [], self::BOTH],
                ['addons_upload', 'admin.addon.bulk-import', [], self::FOOD],
                ['addons_download', 'admin.addon.bulk-export-index', [], self::FOOD],
            ],
            'reviews' => [
                ['reviews_all', 'panel:reviews'],
                ['reviews_kind', 'admin.item.reviews', [], self::BOTH],
            ],
        ],
        'people' => [
            'customers' => [
                ['customers_all', 'panel:customers'],
                ['customers_list', 'admin.users.customer.list'],
                ['subscribers_mail', 'admin.users.customer.subscribed'],
                ['people_numbers', 'admin.users.dashboard'],
            ],
            'riders' => [
                ['riders_all', 'panel:couriers'],
                ['riders_list', 'admin.users.delivery-man.list'],
                ['riders_new', 'admin.users.delivery-man.new'],
                ['rider_add', 'admin.users.delivery-man.add'],
                ['rider_reviews', 'admin.users.delivery-man.reviews.list'],
                ['vehicles', 'admin.users.delivery-man.vehicle.list'],
            ],
            'support' => [
                ['chats', 'admin.message.list'],
                ['tickets', 'panel:tickets'],
                ['contact', 'admin.users.contact.contact-list'],
            ],
            'wallets' => [
                ['wallet_add', 'admin.users.customer.wallet.add-fund'],
                ['wallet_report', 'admin.users.customer.wallet.report'],
                ['wallet_bonus', 'admin.users.customer.wallet.bonus.add-new'],
                ['points_report', 'admin.users.customer.loyalty-point.report'],
            ],
        ],
        'grow' => [
            'coupons' => [
                ['coupons_all', 'panel:promotions'],
                ['coupons_kind', 'admin.coupon.add-new', [], self::BOTH],
                ['cashback', 'admin.users.cashback.add-new'],
            ],
            'banners' => [
                ['banners', 'admin.banner.add-new', [], self::BOTH],
                ['banners_more', 'admin.promotional-banner.add-new', [], self::BOTH],
            ],
            'campaigns' => [
                ['campaigns_stores', 'admin.campaign.list', ['type' => 'basic'], self::BOTH],
                ['campaigns_products', 'admin.campaign.list', ['type' => 'item'], self::BOTH],
                ['flash_sales', 'admin.flash-sale.add-new', [], self::GROCERY],
            ],
            'ads' => [
                ['ads', 'admin.advertisement.index', [], self::BOTH],
                ['ads_requests', 'admin.advertisement.requestList', [], self::BOTH],
                ['ad_add', 'admin.advertisement.create', [], self::BOTH],
            ],
            'push' => [['push', 'admin.notification.add-new', [], self::BOTH]],
            'xp' => [
                ['xp_levels', 'admin.users.customer.xp.levels'],
                ['xp_challenges', 'admin.users.customer.xp.challenges'],
                ['scratch', 'admin.users.customer.scratch.index'],
                ['xp_people', 'admin.users.customer.xp.users'],
                ['xp_watch', 'admin.users.customer.xp.monitoring'],
                ['xp_settings', 'admin.users.customer.xp.settings'],
            ],
            'spots' => [
                ['spots_week', 'panel:spots'],
                ['spots_places', 'panel:spotPlaces'],
                ['spots_votes', 'panel:spotVotes'],
                ['spots_reviews', 'panel:spotReviews'],
                ['spots_ideas', 'panel:spotSubmissions'],
                ['spots_winners', 'panel:spotWinners'],
                ['spots_vouchers', 'panel:spotPrizes'],
                ['spots_voters', 'panel:spotVoters'],
                ['spots_settings', 'panel:spotTools'],
                ['spots_places_edit', 'admin.places.index'],
                ['spots_categories', 'admin.places.categories.index'],
                ['spots_offers', 'admin.places.offers.index'],
                ['spots_banners', 'admin.places.banners.index'],
                ['spots_zones', 'admin.places.zones.index'],
                ['~spots_board', 'admin.places.leaderboard.index'],
                ['~spots_prizes', 'admin.places.prizes.index'],
                ['~spots_sent', 'admin.places.submissions.index'],
            ],
        ],
        'money' => [
            'payouts' => [
                ['payouts_all', 'panel:payouts'],
                ['payouts_stores', 'admin.transactions.store.withdraw_list'],
                ['payouts_stores_auto', 'admin.transactions.store-disbursement.list', ['status' => 'all']],
                ['payouts_riders_auto', 'admin.transactions.dm-disbursement.list', ['status' => 'all']],
                ['payouts_riders', 'admin.transactions.provide-deliveryman-earnings.index'],
                ['payout_methods', 'admin.transactions.withdraw-method.list'],
            ],
            'cash' => [['cash', 'admin.transactions.account-transaction.index']],
            'reports' => [
                ['report_money', 'admin.transactions.report.day-wise-report'],
                ['report_orders', 'admin.transactions.report.order-report'],
                ['report_stores', 'admin.transactions.report.store-summary-report'],
                ['report_products', 'admin.transactions.report.item-wise-report'],
                ['report_expenses', 'admin.transactions.report.expense-report'],
                ['report_payouts', 'admin.transactions.report.disbursement_report'],
            ],
            'taxes' => [
                ['tax_waddy', 'admin.transactions.report.getTaxReport'],
                ['tax_stores', 'admin.transactions.report.vendorWiseTaxes'],
                ['tax_rates', 'taxvat.index'],
                ['tax_settings', 'taxvat.systemTaxvat', ['type' => 'vendor']],
            ],
        ],
        'settings' => [
            'business' => [
                ['business', 'admin.business-settings.business-setup'],
                ['~set_order', 'admin.business-settings.business-setup', ['tab' => 'order']],
                ['~set_store', 'admin.business-settings.business-setup', ['tab' => 'store']],
                ['~set_customer', 'admin.business-settings.business-setup', ['tab' => 'customer']],
                ['~set_refund', 'admin.business-settings.business-setup', ['tab' => 'refund-settings']],
                ['~set_payouts', 'admin.business-settings.business-setup', ['tab' => 'disbursement']],
                ['~set_sorting', 'admin.business-settings.business-setup', ['tab' => 'priority']],
                ['~set_live', 'admin.business-settings.business-setup', ['tab' => 'websocket']],
                ['quick', 'panel:settings'],
                ['modules', 'admin.business-settings.module.index'],
                ['qr', 'admin.business-settings.qr-code'],
            ],
            'delivery' => [
                ['zones', 'admin.business-settings.zone.home'],
                ['zones_fees', 'panel:zones'],
                ['set_rider', 'admin.business-settings.business-setup', ['tab' => 'deliveryman']],
            ],
            'apps' => [
                ['app_versions', 'admin.business-settings.app-settings'],
                ['sign_in', 'admin.business-settings.login-settings.index'],
                ['~sign_in_address', 'admin.business-settings.login_url_page'],
            ],
            'payment' => [
                ['payment_cards', 'admin.business-settings.third-party.payment-method'],
                ['payment_bank', 'admin.business-settings.offline'],
            ],
            'messages' => [
                ['notices', 'admin.business-settings.notification_setup'],
                ['push_texts', 'admin.business-settings.fcm-index'],
                ['emails', 'admin.business-settings.email-setup', ['type' => 'admin', 'tab' => 'forgot-password']],
                ['sms', 'admin.business-settings.third-party.sms-module'],
                ['mail', 'admin.business-settings.third-party.mail-config'],
            ],
            'texts' => [
                ['terms', 'admin.business-settings.terms-and-conditions'],
                ['privacy', 'admin.business-settings.privacy-policy'],
                ['about', 'admin.business-settings.about-us'],
                ['refund_policy', 'admin.business-settings.refund'],
                ['cancel_policy', 'admin.business-settings.cancelation'],
                ['shipping_policy', 'admin.business-settings.shipping-policy'],
                ['social', 'admin.business-settings.social-media.index'],
                ['languages', 'admin.business-settings.language.index'],
            ],
            'team' => [
                ['team', 'admin.users.employee.list'],
                ['team_add', 'admin.users.employee.add-new'],
                ['roles', 'admin.users.custom-role.add'],
                ['~admins', 'panel:admins'],
            ],
            'connections' => [
                ['maps', 'admin.business-settings.third-party.config-setup'],
                ['firebase', 'admin.business-settings.fcm-config'],
                ['otp', 'admin.business-settings.third-party.firebase_otp_index'],
                ['social_login', 'admin.business-settings.third-party.social-login.view'],
                ['robots', 'admin.business-settings.third-party.recaptcha_index'],
                ['storage', 'admin.business-settings.third-party.storage_connection_index'],
                ['meta', 'admin.business-settings.third-party.meta_capi_index'],
                ['pictures', 'admin.business-settings.file-manager.index'],
                ['clean', 'admin.business-settings.db-index'],
            ],
        ],
    ];

    /** Pages that are on no list above, such as one order or an edit page: route => entry.tab. The first that fits counts. */
    private const PLACES = [
        'admin.dashboard' => 'home.today',
        'admin.panel.live' => 'orders.live', 'admin.dispatch.*' => 'orders.live',
        'admin.refund.*' => 'orders.refunds', 'admin.order.offline*' => 'orders.transfers', 'admin.pos.*' => 'orders.order_add',
        'admin.order.*' => 'orders.history', 'admin.transactions.order.*' => 'orders.history',
        'admin.store.pending-requests' => 'stores.applications', 'admin.store.deny-requests' => 'stores.applications',
        'admin.store.withdraw*' => 'money.payouts', 'admin.store.*' => 'stores.stores', 'admin.vet-clinic.*' => 'stores.stores',
        'admin.transactions.store.view' => 'stores.stores', 'admin.business-settings.subscriptionackage.*' => 'stores.plans',
        'admin.item.catalog.*' => 'products.catalogue', 'admin.item.feeds.*' => 'products.files', 'admin.*.bulk-*' => 'products.files', 'admin.item.reviews*' => 'products.reviews',
        'admin.item.approval_list' => 'products.approvals', 'admin.item.requested_item_view' => 'products.approvals',
        'admin.item.*' => 'products.products', 'admin.transactions.item.*' => 'products.products', 'admin.report.stock-report' => 'products.products',
        'admin.category.*' => 'products.categories', 'admin.cuisine.*' => 'products.categories', 'admin.addon.*' => 'products.categories',
        'admin.unit.*' => 'products.units', 'admin.attribute.*' => 'products.units', 'admin.brand.*' => 'products.units', 'admin.common-condition.*' => 'products.units',
        'admin.users.cashback.*' => 'grow.coupons', 'admin.users.customer.xp.*' => 'grow.xp', 'admin.users.customer.scratch.*' => 'grow.xp',
        'admin.users.custom-role.*' => 'settings.team', 'admin.users.employee.*' => 'settings.team',
        'admin.users.delivery-man.*' => 'people.riders', 'admin.users.contact.*' => 'people.support', 'admin.message.*' => 'people.support',
        'admin*.customer.wallet.*' => 'people.wallets', 'admin*.customer.loyalty-point.*' => 'people.wallets',
        'admin.users.*' => 'people.customers', 'admin.customer.*' => 'people.customers', 'admin.transactions.customer.*' => 'people.customers',
        'admin.coupon.*' => 'grow.coupons', 'admin.banner.*' => 'grow.banners', 'admin.promotional-banner.*' => 'grow.banners',
        'admin.campaign.*' => 'grow.campaigns', 'admin.flash-sale.*' => 'grow.campaigns', 'admin.advertisement.*' => 'grow.ads',
        'admin.notification.*' => 'grow.push', 'admin.places.*' => 'grow.spots',
        'admin.transactions.account-transaction.*' => 'money.cash', '*.report.vendorTax' => 'money.taxes', 'taxvat.*' => 'money.taxes',
        '*.report.*' => 'money.reports', 'admin.transactions.*' => 'money.payouts',
        'admin.business-settings.zone.*' => 'settings.delivery', 'admin.business-settings.language.*' => 'settings.texts',
        'admin.business-settings.offline*' => 'settings.payment', 'admin.business-settings.third-party.*' => 'settings.connections',
        'admin.business-settings.email-setup' => 'settings.messages', 'admin.business-settings.social-media.*' => 'settings.texts',
        'admin.social-login.*' => 'settings.connections', 'admin.file-manager.*' => 'settings.connections', 'admin.business-settings.file-manager.*' => 'settings.connections',
        'admin.business-settings.*' => 'settings.business', 'admin.settings' => 'settings.team',
    ];

    /** Tabs and entries that show how many things wait for somebody: tab => its count in Frame::counts(). */
    public const COUNTED = [
        'orders.refunds' => 'refunds', 'orders.transfers' => 'transfers', 'stores.applications' => 'applications', 'stores.papers' => 'papers',
        'products.approvals' => 'approvals', 'people.support' => 'support', 'money.payouts' => 'payouts',
    ];

    /** @return array<string, array{key: string, url: string, active: bool, tabs: array}> */
    public static function entries(): array
    {
        [$here, $hereTab, $herePage] = self::here();
        $entries = [];
        foreach (self::PAGES as $key => $tabs) {
            $shown = [];
            foreach ($tabs as $tab => $pages) {
                $open = [];
                foreach ($pages as $page) {
                    if ($made = self::page($page)) {
                        $open[] = $made + ['active' => $key === $here && $tab === $hereTab && $made['key'] === $herePage];
                    }
                }
                if ($first = collect($open)->firstWhere('hidden', false)) {
                    $shown[$tab] = ['key' => $tab, 'url' => $first['url'], 'active' => $key === $here && $tab === $hereTab, 'count' => self::COUNTED["$key.$tab"] ?? null, 'pages' => $open];
                }
            }
            if ($shown) {
                $entries[$key] = ['key' => $key, 'url' => reset($shown)['url'], 'active' => $key === $here, 'tabs' => $shown];
            }
        }

        return $entries;
    }

    /** Waddy's kinds of store that this person works with: Food, Grocery, Pets. */
    public static function modules(): Collection
    {
        $kept = request()->attributes; // asked for every page of the menu
        if (!$kept->has('wd-modules')) {
            $kept->set('wd-modules', Module::active()->whereIn('module_type', self::BOTH)
                ->when(auth('admin')->user()?->zone_id, fn ($query, $zone) => $query->whereHas('zones', fn ($zones) => $zones->where('zone_id', $zone)))
                ->orderByRaw("module_type = 'food' desc")->orderBy('id')->get());
        }

        return $kept->get('wd-modules');
    }

    /** The choice of kind above the open page: empty when the page shows all of them. */
    public static function choices(): array
    {
        [$entry, $tab, $key] = self::here();
        $page = collect(self::PAGES[$entry][$tab] ?? [])->first(fn ($page) => ltrim($page[0], '~') === $key);
        $types = $page[3] ?? [];
        $current = self::current($types);

        return $types ? self::modules()->whereIn('module_type', $types)->map(fn ($module) => [
            'name' => $module->module_name, 'active' => $module->id === $current?->id, 'url' => self::url($page[1], $page[2] ?? [], $module, true),
        ])->values()->all() : [];
    }

    /** The name of the open page. */
    public static function title(): string
    {
        [$entry, , $page] = self::here();

        return __('admin.' . ($page ? "page_$page" : ($entry ?? 'home')));
    }

    /** The panel's sections with an address of their own. */
    public static function sections(): array
    {
        return ['home', 'spots', 'settings', 'spotTools', ...array_keys(Panel::RESOURCES)];
    }

    /** The kind of store the person works in now, when the page has it, else the first one the page has. */
    private static function current(array $types): ?Module
    {
        $fits = self::modules()->whereIn('module_type', $types);

        return $fits->firstWhere('id', (int) (config('module.current_module_id') ?: session('current_module'))) ?? $fits->first();
    }

    private static function page(array $page): ?array
    {
        [$key, $route] = $page;
        $module = null;
        if ($types = $page[3] ?? []) {
            $module = self::current($types);
        }
        if (($types && !$module) || !self::may($route) || (isset($page[4]) && !Helpers::get_mail_status($page[4]))) {
            return null;
        }

        return ['key' => ltrim($key, '~'), 'hidden' => $key[0] === '~', 'url' => self::url($route, $page[2] ?? [], $module)];
    }

    private static function may(string $route): bool
    {
        if ($route === 'admin.panel.live') {
            return Panel::allowed('orders');
        }
        if (!str_starts_with($route, 'panel:')) {
            // The old numbers show sales: they open for everybody, but are offered only to those who may see reports.
            return AdminAccess::can($route === 'admin.dashboard' ? 'admin.transactions.report.day-wise-report' : $route);
        }
        $section = substr($route, 6);

        return match ($section) {
            'home' => true,
            'spotTools' => Panel::allowed('spots'),
            default => Panel::allowed($section),
        };
    }

    private static function url(string $route, array $with, ?Module $module, bool $choose = false): string
    {
        if (str_starts_with($route, 'panel:')) {
            $section = substr($route, 6);

            return $section === 'home' ? route('admin.panel.index') : route('admin.panel.section', $section);
        }
        $with = array_map(fn ($value) => $value === '{module}' ? $module->id : $value, $with);
        // The address says the kind only when it is not the one already chosen.
        if ($module && ($choose || $module->id !== (int) session('current_module'))) {
            $with['module_id'] = $module->id;
        }

        return route($route, $with);
    }

    /** @return array{0: ?string, 1: ?string, 2: ?string} the entry, tab and page that are open */
    private static function here(): array
    {
        $request = request();
        $name = (string) $request->route()?->getName();
        if (in_array($name, ['admin.panel.index', 'admin.panel.section'], true)) {
            $name = 'panel:' . ($request->route('section') ?? 'home');
        }
        $best = [null, null, null];
        $most = -1;
        foreach (self::PAGES as $entry => $tabs) {
            foreach ($tabs as $tab => $pages) {
                foreach ($pages as $page) {
                    $with = $page[2] ?? [];
                    unset($with['module']);
                    $fits = $page[1] === $name && !array_filter($with, fn ($value, $key) => (string) ($request->route($key) ?? $request->query($key)) !== (string) $value, ARRAY_FILTER_USE_BOTH);
                    if ($fits && count($with) > $most) {
                        $best = [$entry, $tab, ltrim($page[0], '~')];
                        $most = count($with);
                    }
                }
            }
        }
        if ($best[0]) {
            return $best;
        }
        foreach (self::PLACES as $pattern => $place) {
            if (Str::is($pattern, $name)) {
                return [...explode('.', $place), null];
            }
        }

        return $best;
    }

    /** Is this route's page somewhere in the menu? For the test that no page is forgotten. */
    public static function knows(string $name): bool
    {
        $listed = collect(self::PAGES)->flatten(1)->flatten(1)->pluck(1);

        return $listed->contains($name) || collect(array_keys(self::PLACES))->contains(fn ($pattern) => Str::is($pattern, $name));
    }

    /** @return string[] every text the menu needs, for the test of both languages */
    public static function names(): array
    {
        $names = array_keys(self::PAGES);
        foreach (self::PAGES as $tabs) {
            foreach ($tabs as $tab => $pages) {
                array_push($names, "tab_$tab", ...array_map(fn ($page) => 'page_' . ltrim($page[0], '~'), $pages));
            }
        }

        return array_values(array_unique($names));
    }
}
