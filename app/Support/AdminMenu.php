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
        'board' => 'live preparing ready on the way dispatch late no rider مباشر توزيع متأخر بدون مندوب',
        'chats' => 'support inbox chat tickets messages دعم رسائل محادثات شكوى',
        'refunds' => 'complaint money back شكوى شكاوى استرجاع',
        'set_company' => 'logo name address country time zone شعار الشركة العنوان',
        'set_fees' => 'commission free delivery extra charge service fee cash cod عمولة العمولة رسوم الخدمة توصيل مجاني كاش',
        'set_orders' => 'scheduled pickup takeaway handover code packaging مجدول استلام كود التسليم تغليف',
        'set_complaints' => 'refund return money back استرجاع شكوى',
        'set_stores' => 'approval registration gallery reviews reply cash limit موافقة تسجيل المتاجر الرد',
        'set_customers' => 'wallet loyalty points referral guest checkout ramadan محفظة نقاط الولاء دعوة ضيف رمضان',
        'set_payouts' => 'disbursement automatic minimum تحويل تلقائي حد أدنى',
        'set_reasons' => 'cancel cancellation reasons refund automated message إلغاء أسباب الإلغاء رسائل جاهزة',
        'set_lists' => 'sorting sort order priority popular recommended new stores products ترتيب فرز الأكثر الأشهر المتاجر المنتجات',
        'set_careful' => 'maintenance currency time zone subscription model business صيانة عملة العملة التوقيت اشتراك',
        'set_riders' => 'tips dispatch cash limit employee freelance إكرامية توزيع حد النقدية موظف',
        'set_versions' => 'update version android ios store link تحديث إصدار',
        'zones' => 'area polygon border map delivery fee price surge peak rush cash limit منطقة مناطق خريطة حدود سعر رسوم التوصيل زيادة زحمة',
        'zones_ask' => 'zone requests demand launch new area طلبات منطقة جديدة',
        'set_cards' => 'card gateway noon payment key webhook test live digital بطاقة دفع بوابة مفتاح نون',
        'set_signin' => 'login password google apple facebook phone verification دخول كلمة السر جوجل أبل فيسبوك تأكيد',
        'set_doors' => 'login url address admin store رابط الدخول عنوان الإدارة المتجر',
        'set_codes' => 'sms otp firebase twilio akedly verification code رسائل كود تأكيد',
        'set_mail' => 'smtp server host port email password test بريد خادم تجربة',
        'set_maps' => 'google maps key خرائط جوجل مفتاح',
        'set_firebase' => 'fcm push notifications service account key إشعارات مفتاح',
        'set_social' => 'google apple facebook login client id secret جوجل أبل فيسبوك',
        'set_robots' => 'recaptcha captcha spam روبوت',
        'set_files' => 's3 aws storage bucket cdn pictures تخزين صور ملفات',
        'set_meta' => 'facebook ads conversions pixel dataset token إعلانات فيسبوك',
        'set_live' => 'websocket socket port rider اتصال مباشر المندوب',
        'payment_bank' => 'instapay vodafone cash wallet iban account offline payment تحويل انستاباي فودافون كاش محفظة حساب دفع',
        'clean' => 'database delete old carts codes logs space tables قاعدة البيانات حذف قديم سلة أكواد مساحة',
        'team' => 'employee staff admin admins sign out password موظف موظفين مشرف مشرفين كلمة السر المرور',
        'roles' => 'permission صلاحيات',
        'payouts_all' => 'withdraw withdrawal rider earnings disbursement automatic approve سحب أرباح المندوبين تحويل',
        'cash' => 'collect cash in hand تحصيل نقدية',
        'push_add' => 'notification message إشعار إشعارات رسالة',
        'ads' => 'advertisement promote إعلان إعلانات',
        'flash_sales' => 'discount offer خصم عرض عروض',
        'xp_levels' => 'points badge prize reward loyalty نقاط شارة جائزة جوائز مكافأة ولاء',
        'xp_settings' => 'points happy hour streak multiplier نقاط مضاعفة ساعة سعيدة',
        'xp_people' => 'points top customers نقاط أكثر العملاء',
        'community' => 'poll vote survey event announcement maadi suggestion استطلاع تصويت رأي فعالية فعاليات إعلان معادي اقتراح',
        'spots_week' => 'race leaderboard board سباق ترتيب ودي',
        'spots_places' => 'cafe restaurant venue link counter مقهى كافيه مطعم رابط',
        'spots_lists' => 'category zone area kind تصنيف منطقة نوع',
        'spots_rules' => 'draw prize voucher xp points settings سحب جائزة قسيمة نقاط إعدادات',
        'spots_winners' => 'voucher prize code draw قسيمة جائزة كود سحب',
        'spots_ideas' => 'submission sent hidden gem اقتراح مكان',
        'scratch' => 'printed code winners box كود مطبوع فائز علبة',
        'customers_all' => 'client account wallet block user حظر حساب مستخدم محفظة رصيد',
        'wallet_report' => 'balance add money credit fund transactions رصيد إضافة حركة حركات المحفظة',
        'riders_all' => 'courier driver delivery man rating cash block سائق سائقين حظر نقدية',
        'vehicles' => 'bike motorcycle car distance extra fee دراجة موتوسيكل سيارة مسافة',
        'stores_all' => 'restaurant vendor merchant commission hours owner password مطعم مطاعم عمولة مواعيد كلمة السر',
        'vets' => 'veterinary doctor pets animal hospital بيطري دكتور حيوانات عيادة مستشفى',
        'searches' => 'search missing wanted not found demand بحث عمليات البحث ناقص مطلوب غير موجود',
        'papers' => 'licence tax card register expiry verification bank رخصة بطاقة ضريبية سجل تجاري انتهاء',
        'categories' => 'sub category main picture featured order upload import export bulk تصنيف فرعي رئيسي صورة مميز ترتيب رفع',
        'types' => 'cuisine kind of kitchen shop مطبخ نوع المتجر',
        'addons' => 'extras upload import export bulk زيادات رفع',
        'units' => 'kg piece gram كجم قطعة جرام',
        'options' => 'attribute size colour variation مقاس لون صفة',
        'reviews_all' => 'rating comment stars reply hide تقييم تعليق نجوم رد إخفاء',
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
                ['board', 'admin.orders.board'],
                ['map', 'admin.panel.live'],
                ['~orders_later', 'admin.orders.open', ['which' => 'later']],
                ['~orders_old', 'admin.orders.open', ['which' => 'old']],
            ],
            'history' => [
                ['orders_all', 'panel:orders'],
            ],
            'refunds' => [['refunds', 'admin.orders.refunds']],
            'transfers' => [['transfers', 'admin.orders.transfers', [], [], 'offline_payment_status']],
            'order_add' => [['order_add', 'admin.pos.index', [], self::BOTH]],
        ],
        'stores' => [
            'stores' => [
                ['stores_all', 'admin.stores.index'],
                ['store_add', 'admin.stores.new'],
                ['recommended', 'admin.store.recommended_store', [], self::BOTH],
                ['stores_upload', 'admin.store.bulk-import', [], self::BOTH],
                ['stores_download', 'admin.store.bulk-export-index', [], self::BOTH],
            ],
            'applications' => [
                ['applications_new', 'admin.stores.applications'],
                ['~applications_refused', 'admin.stores.applications', ['show' => 'refused']],
            ],
            'papers' => [['papers', 'admin.stores.papers']],
            'clinics' => [
                ['vets', 'admin.stores.clinics'],
                ['vets_waiting', 'admin.stores.clinics.applications'],
                ['~vets_refused', 'admin.stores.clinics.applications', ['show' => 'refused']],
                ['~vet_add', 'admin.stores.clinics.new'],
            ],
            'plans' => [
                ['plans', 'admin.business-settings.subscriptionackage.index'],
                ['subscribers', 'admin.business-settings.subscriptionackage.subscriberList'],
                ['plan_settings', 'admin.business-settings.subscriptionackage.settings'],
            ],
        ],
        'products' => [
            'products' => [
                ['products_all', 'admin.products.index'],
                ['product_add', 'admin.products.pick', ['for' => 'new']],
                ['~products_store', 'admin.products.pick'],
                ['~low_stock', 'admin.products.index', ['show' => 'low']],
            ],
            'approvals' => [['approvals', 'admin.products.approvals']],
            'categories' => [
                ['categories', 'admin.lists.categories.index'],
                ['~categories_own', 'admin.lists.categories.index', ['of' => 'stores']],
                ['types', 'admin.lists.types.index'],
                ['addons', 'admin.lists.addons.index'],
                ['addon_groups', 'admin.lists.addon-groups.index'],
            ],
            'units' => [
                ['units', 'admin.lists.units.index'],
                ['options', 'admin.lists.options.index'],
            ],
            'catalogue' => [['catalogue', 'admin.item.catalog.index', [], self::GROCERY]],
            'files' => [
                ['feeds', 'admin.item.feeds.index', [], self::GROCERY],
                ['products_upload', 'admin.products.pick', ['for' => 'upload']],
            ],
            'reviews' => [
                ['reviews_all', 'admin.reviews.index'],
                ['~reviews_waiting', 'admin.reviews.index', ['show' => 'waiting']],
            ],
        ],
        'people' => [
            'customers' => [
                ['customers_all', 'admin.people.customers'],
                ['~customers_quiet', 'admin.people.customers', ['show' => 'quiet']],
                ['~customers_blocked', 'admin.people.customers', ['show' => 'blocked']],
                ['subscribers_mail', 'admin.people.emails'],
            ],
            'riders' => [
                ['riders_all', 'admin.people.riders'],
                ['~riders_on', 'admin.people.riders', ['show' => 'on']],
                ['~riders_blocked', 'admin.people.riders', ['show' => 'blocked']],
                ['riders_new', 'admin.people.riders.applications'],
                ['rider_add', 'admin.people.riders.new'],
                ['rider_reviews', 'admin.people.riders.reviews'],
                ['vehicles', 'admin.people.riders.vehicles'],
            ],
            'support' => [
                ['chats', 'admin.message.list'],
                ['contact', 'admin.people.messages'],
            ],
            'wallets' => [
                ['wallet_report', 'admin.people.wallets', ['which' => 'money']],
                ['points_report', 'admin.people.wallets', ['which' => 'points']],
                ['wallet_bonus', 'admin.people.bonuses'],
            ],
        ],
        'grow' => [
            'coupons' => [
                ['coupons_all', 'admin.grow.coupons'],
                ['~coupon_add', 'admin.grow.coupons', ['add' => 1]],
                ['~coupons_stores', 'admin.grow.coupons', ['show' => 'stores']],
                ['cashback', 'admin.grow.cashback'],
            ],
            'banners' => [
                ['banners', 'admin.grow.banners'],
                ['~banner_add', 'admin.grow.banners', ['add' => 1]],
                ['~banners_stores', 'admin.grow.banners', ['show' => 'stores']],
            ],
            'campaigns' => [
                ['campaigns_stores', 'admin.grow.campaigns'],
                ['~campaign_add', 'admin.grow.campaigns', ['add' => 1]],
                ['flash_sales', 'admin.grow.sales'],
                ['~sale_add', 'admin.grow.sales', ['add' => 1]],
            ],
            'ads' => [
                ['ads', 'admin.grow.ads'],
                ['~ads_requests', 'admin.grow.ads', ['show' => 'waiting']],
                ['~ad_add', 'admin.grow.ads', ['add' => 1]],
            ],
            'push' => [
                ['push', 'admin.grow.push'],
                ['~push_add', 'admin.grow.push', ['add' => 1]],
            ],
            'xp' => [
                ['xp_levels', 'admin.grow.xp'],
                ['xp_challenges', 'admin.grow.xp.challenges'],
                ['~xp_challenge_add', 'admin.grow.xp.challenges', ['add' => 1]],
                ['xp_people', 'admin.grow.xp.people'],
                ['~xp_watch', 'admin.grow.xp.people', ['show' => 'week']],
                ['xp_settings', 'admin.grow.xp.rules'],
                ['scratch', 'admin.grow.scratch'],
                ['~scratch_add', 'admin.grow.scratch', ['add' => 1]],
            ],
            'community' => [
                ['community', 'admin.grow.community'],
                ['~community_add', 'admin.grow.community.new'],
            ],
            'spots' => [
                ['spots_week', 'admin.grow.spots'],
                ['spots_places', 'admin.grow.spots.places'],
                ['~spots_place_add', 'admin.grow.spots.places.new'],
                ['spots_votes', 'admin.grow.spots.votes'],
                ['~spots_voters', 'admin.grow.spots.votes', ['show' => 'people']],
                ['spots_reviews', 'admin.grow.spots.reviews'],
                ['spots_ideas', 'admin.grow.spots.ideas'],
                ['spots_winners', 'admin.grow.spots.winners'],
                ['~spots_vouchers', 'admin.grow.spots.winners', ['show' => 'open']],
                ['spots_lists', 'admin.grow.spots.lists'],
                ['spots_rules', 'admin.grow.spots.rules'],
            ],
            'searches' => [
                ['searches', 'admin.grow.searches'],
                ['~searches_hidden', 'admin.grow.searches', ['show' => 'hidden']],
            ],
        ],
        'money' => [
            'payouts' => [
                ['payouts_all', 'admin.money.payouts'],
                ['payout_methods', 'admin.money.methods'],
            ],
            'cash' => [['cash', 'admin.money.cash']],
            'reports' => [
                ['report_money', 'admin.money.reports', ['which' => 'money']],
                ['report_orders', 'admin.money.reports', ['which' => 'orders']],
                ['report_stores', 'admin.money.reports', ['which' => 'stores']],
                ['report_products', 'admin.money.reports', ['which' => 'products']],
                ['report_expenses', 'admin.money.reports', ['which' => 'expenses']],
                ['report_payouts', 'admin.money.reports', ['which' => 'payouts']],
            ],
            'taxes' => [
                ['tax_waddy', 'admin.money.taxes', ['which' => 'waddy']],
                ['tax_stores', 'admin.money.taxes', ['which' => 'stores']],
                ['tax_rates', 'taxvat.index'],
                ['tax_settings', 'taxvat.systemTaxvat', ['type' => 'vendor']],
            ],
        ],
        'settings' => [
            'business' => [
                ['set_company', 'admin.setup.show', ['page' => 'company']],
                ['set_fees', 'admin.setup.show', ['page' => 'fees']],
                ['set_orders', 'admin.setup.show', ['page' => 'orders']],
                ['set_complaints', 'admin.setup.show', ['page' => 'complaints']],
                ['set_stores', 'admin.setup.show', ['page' => 'stores']],
                ['set_customers', 'admin.setup.show', ['page' => 'customers']],
                ['set_payouts', 'admin.setup.show', ['page' => 'payouts']],
                ['set_reasons', 'admin.setup.reasons'],
                ['set_careful', 'admin.setup.show', ['page' => 'careful']],
                ['set_lists', 'admin.setup.show', ['page' => 'lists']],
                ['modules', 'admin.business-settings.module.index'],
                ['qr', 'admin.business-settings.qr-code'],
            ],
            'delivery' => [
                ['zones', 'admin.zones.index'],
                ['zones_ask', 'admin.zones.requests'],
                ['set_riders', 'admin.setup.show', ['page' => 'riders']],
            ],
            'apps' => [
                ['set_versions', 'admin.setup.show', ['page' => 'versions']],
                ['set_signin', 'admin.setup.show', ['page' => 'signin']],
                ['set_doors', 'admin.setup.show', ['page' => 'doors']],
            ],
            'payment' => [
                ['set_cards', 'admin.setup.show', ['page' => 'cards']],
                ['payment_bank', 'admin.setup.transfers'],
            ],
            'messages' => [
                ['notices', 'admin.business-settings.notification_setup'],
                ['push_texts', 'admin.business-settings.fcm-index'],
                ['emails', 'admin.business-settings.email-setup', ['type' => 'admin', 'tab' => 'forgot-password']],
                ['set_codes', 'admin.setup.show', ['page' => 'codes']],
                ['set_mail', 'admin.setup.show', ['page' => 'mail']],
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
                ['team', 'admin.team.index'],
                ['~team_add', 'admin.team.index', ['add' => 1]],
                ['roles', 'admin.team.roles'],
            ],
            'connections' => [
                ['set_maps', 'admin.setup.show', ['page' => 'maps']],
                ['set_firebase', 'admin.setup.show', ['page' => 'firebase']],
                ['set_social', 'admin.setup.show', ['page' => 'social']],
                ['set_robots', 'admin.setup.show', ['page' => 'robots']],
                ['set_files', 'admin.setup.show', ['page' => 'files']],
                ['set_meta', 'admin.setup.show', ['page' => 'meta']],
                ['set_live', 'admin.setup.show', ['page' => 'live']],
                ['pictures', 'admin.business-settings.file-manager.index'],
                ['clean', 'admin.setup.clean'],
            ],
        ],
    ];

    /** Pages that are on no list above, such as one order or an edit page: route => entry.tab. The first that fits counts. */
    private const PLACES = [
        'admin.dashboard' => 'home.today', 'admin.home.*' => 'home.today',
        'admin.panel.live' => 'orders.live', 'admin.dispatch.*' => 'orders.live',
        'admin.orders.*' => 'orders.live', 'admin.refund.*' => 'orders.refunds', 'admin.order.offline*' => 'orders.transfers', 'admin.pos.*' => 'orders.order_add',
        'admin.order.*' => 'orders.history', 'admin.transactions.order.*' => 'orders.history',
        'admin.stores.papers*' => 'stores.papers', 'admin.stores.clinics*' => 'stores.clinics', 'admin.stores.*' => 'stores.stores', 'admin.store.*' => 'stores.stores',
        'admin.business-settings.subscriptionackage.*' => 'stores.plans',
        'admin.item.catalog.*' => 'products.catalogue', 'admin.item.feeds.*' => 'products.files', 'admin.products.store.bulk-*' => 'products.files', 'admin.reviews.*' => 'products.reviews',
        'admin.products.approvals' => 'products.approvals', 'admin.products.*' => 'products.products', 'admin.item.*' => 'products.products',
        'admin.lists.units.*' => 'products.units', 'admin.lists.options.*' => 'products.units', 'admin.lists.*' => 'products.categories',
        'admin.brand.*' => 'products.units', 'admin.common-condition.*' => 'products.units',
        'admin.team.*' => 'settings.team',
        'admin.people.rider*' => 'people.riders', 'admin.message.*' => 'people.support',
        'admin.people.wallets' => 'people.wallets', 'admin.people.bonuses*' => 'people.wallets', 'admin.people.messages*' => 'people.support', 'admin.people.*' => 'people.customers',
        'admin.users.*' => 'people.customers', 'admin.customer.*' => 'people.customers',
        'admin.grow.banners*' => 'grow.banners', 'admin.grow.campaigns*' => 'grow.campaigns', 'admin.grow.sales*' => 'grow.campaigns.flash_sales', 'admin.grow.ads*' => 'grow.ads', 'admin.grow.push*' => 'grow.push', 'admin.grow.scratch*' => 'grow.xp.scratch', 'admin.grow.xp*' => 'grow.xp',
        'admin.grow.community*' => 'grow.community', 'admin.grow.spots.place*' => 'grow.spots.spots_places', 'admin.grow.spots*' => 'grow.spots', 'admin.grow.*' => 'grow.coupons',
        'admin.money.payouts*' => 'money.payouts', 'admin.money.methods*' => 'money.payouts', 'admin.money.cash*' => 'money.cash', 'admin.money.reports' => 'money.reports', 'admin.money.taxes' => 'money.taxes', 'taxvat.*' => 'money.taxes',
        '*.report.*' => 'money.reports',
        'admin.setup.*' => 'settings.business', 'admin.zones.requests' => 'settings.delivery.zones_ask', 'admin.zones.*' => 'settings.delivery.zones', 'admin.business-settings.language.*' => 'settings.texts',
        'admin.business-settings.email-setup' => 'settings.messages', 'admin.business-settings.social-media.*' => 'settings.texts',
        'admin.file-manager.*' => 'settings.connections', 'admin.business-settings.file-manager.*' => 'settings.connections',
        'admin.business-settings.*' => 'settings.business', 'admin.settings' => 'settings.team',
    ];

    /** Tabs and entries that show how many things wait for somebody: tab => its count in Frame::counts(). */
    public const COUNTED = [
        'orders.refunds' => 'refunds', 'orders.transfers' => 'transfers', 'stores.applications' => 'applications', 'stores.papers' => 'papers', 'stores.clinics' => 'clinics',
        'products.approvals' => 'approvals', 'people.support' => 'support', 'people.riders' => 'joining', 'money.payouts' => 'payouts',
        'grow.campaigns' => 'joins', 'grow.ads' => 'ads', 'grow.spots' => 'spots',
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
        return array_keys(Panel::RESOURCES);
    }

    /** The kind of store the person works in now, when the page has it, else the first one the page has. */
    public static function current(array $types): ?Module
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
            return AdminAccess::can($route === 'admin.dashboard' ? 'admin.money.reports' : $route);
        }
        $section = substr($route, 6);

        return match ($section) {
            'home' => true,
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
                    $fits = $page[1] === $name && !array_filter($with, fn ($value, $key) => !is_scalar($asked = $request->route($key) ?? $request->query($key)) || (string) $asked !== (string) $value, ARRAY_FILTER_USE_BOTH);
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
