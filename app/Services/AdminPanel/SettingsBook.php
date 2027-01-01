<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\BusinessSetting;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Services\FirebaseWorker;
use App\Services\ItemApproval;
use App\Services\OrderComplaintService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Every setting of Waddy's business, on short pages (AD-8): page => card => settings.
 * One description per setting, for the form, the check, the saving and the search. Texts: admin.st_{key} and st_{key}_about.
 */
class SettingsBook
{
    /** The pages in the menu's order. */
    public const PAGES = ['company', 'fees', 'orders', 'complaints', 'stores', 'customers', 'payouts', 'lists', 'careful', 'riders', 'versions', ...ConnectionsBook::PAGES];

    /** Their settings are saved with the password only. */
    public const CAREFUL = ['careful', ...ConnectionsBook::PAGES];

    /** What the form sends for a key that should be taken away. An empty field means: keep it. */
    public const REMOVE = "\0remove";

    private const COUNTRIES = 'AF AX AL DZ AS AD AO AI AQ AG AR AM AW AU AT AZ BS BH BD BB BY BE BZ BJ BM BT BO BQ BA BW BV BR IO BN BG BF BI KH CM CA CV KY CF TD CL CN CX CC CO KM CG CD CK CR CI HR CU CW CY CZ DK DJ DM DO EC EG SV GQ ER EE ET FK FO FJ FI FR GF PF TF GA GM GE DE GH GI GR GL GD GP GU GT GG GN GW GY HT HM VA HN HK HU IS IN ID IR IQ IE IM IL IT JM JP JE JO KZ KE KI KP KR KW KG LA LV LB LS LR LY LI LT LU MO MK MG MW MY MV ML MT MH MQ MR MU YT MX FM MD MC MN ME MS MA MZ MM NA NR NP NL NC NZ NI NE NG NU NF MP NO OM PK PW PS PA PG PY PE PH PN PL PT PR QA RE RO RU RW BL SH KN LC MF PM VC WS SM ST SA SN RS SC SL SG SX SK SI SB SO ZA GS SS ES LK SD SR SJ SZ SE CH SY TW TJ TZ TH TL TG TK TO TT TN TR TM TC TV UG UA AE GB US UM UY UZ VU VE VN VG VI WF EH YE ZM ZW';

    /**
     * Page => card => key => description:
     * [type, 'usual' => used while nothing is saved, 'min', 'max', 'need' => may not be empty, 'blank' => empty is kept as empty and not as 0,
     *  'when' => "other value value": asked only then, 'in' => [setting, part, the form of its value]: a part of a JSON setting,
     *  'of' => the values to choose from, 'at' => kept somewhere else (SettingPlaces), 'has' => a word that has to be in it]
     */
    private static function book(): array
    {
        $switch = ['switch'];
        $on = ['switch', 'usual' => '1'];
        $payout = fn (string $who) => [
            "{$who}_disbursement_time_period" => ['choice', 'usual' => 'daily', 'of' => ['daily', 'weekly', 'monthly'], 'when' => 'disbursement_type automated'],
            "{$who}_disbursement_week_start" => ['list', 'usual' => 'sunday', 'of' => ['saturday', 'sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday'], 'when' => "{$who}_disbursement_time_period weekly"],
            "{$who}_disbursement_create_time" => ['time', 'usual' => '12:00', 'need' => true, 'when' => 'disbursement_type automated'],
            "{$who}_disbursement_min_amount" => ['money', 'when' => 'disbursement_type automated'],
            "{$who}_disbursement_waiting_time" => ['count', 'max' => 60, 'when' => 'disbursement_type automated'],
        ];
        $app = fn (string $end) => [
            "app_minimum_version_android$end" => ['version'], "app_url_android$end" => ['url'],
            "app_minimum_version_ios$end" => ['version'], "app_url_ios$end" => ['url'],
        ];

        return [
            'company' => [
                'name' => ['business_name' => ['text', 'max' => 191, 'need' => true], 'logo' => ['image', 'ratio' => '3 / 1'], 'icon' => ['image', 'ratio' => '1']],
                'contact' => ['phone' => ['phone', 'max' => 20], 'email_address' => ['email', 'max' => 191], 'address' => ['long', 'max' => 500], 'country' => ['list', 'usual' => 'EG', 'of' => 'countries'], 'default_location' => ['place']],
                'words' => ['footer_text' => ['text', 'max' => 191], 'cookies_text' => ['long', 'max' => 1000]],
            ],
            'fees' => [
                'commission' => ['admin_commission' => ['percent'], 'delivery_charge_comission' => ['percent']],
                'extra' => ['additional_charge_status' => $switch, 'additional_charge_name' => ['text', 'max' => 100, 'need' => true, 'when' => 'additional_charge_status 1'], 'additional_charge' => ['money', 'min' => 0.01, 'need' => true, 'blank' => true, 'when' => 'additional_charge_status 1']],
                'free' => [
                    'admin_free_delivery_status' => $switch,
                    'admin_free_delivery_option' => ['choice', 'usual' => 'free_delivery_by_order_amount', 'of' => ['free_delivery_by_order_amount', 'free_delivery_to_all_store'], 'when' => 'admin_free_delivery_status 1'],
                    'free_delivery_over' => ['money', 'min' => 0.01, 'need' => true, 'blank' => true, 'when' => 'admin_free_delivery_option free_delivery_by_order_amount'],
                ],
                'ways' => [
                    'cash_on_delivery' => ['switch', 'in' => ['cash_on_delivery', 'status', 'string']],
                    'partial_payment_status' => $switch,
                    'partial_payment_method' => ['choice', 'usual' => 'both', 'of' => ['cod', 'digital_payment', 'both'], 'when' => 'partial_payment_status 1'],
                ],
            ],
            'orders' => [
                'kinds' => ['home_delivery_status' => $switch, 'takeaway_status' => $switch, 'schedule_order' => $switch, 'schedule_order_slot_duration' => ['count', 'max' => 1440, 'when' => 'schedule_order 1']],
                'start' => ['order_confirmation_model' => ['choice', 'usual' => 'deliveryman', 'of' => ['store', 'deliveryman']], 'store_new_order_at_placement' => $on, 'admin_order_notification' => $switch],
                'codes' => ['handover_code_status' => $switch, 'order_delivery_verification' => $switch],
                'packing' => ['packing_food' => ['switch', 'in' => ['extra_packaging_data', 'food', 'int']], 'packing_grocery' => ['switch', 'in' => ['extra_packaging_data', 'grocery', 'int']]],
            ],
            'complaints' => [
                'complaints' => ['refund_active_status' => $switch, OrderComplaintService::WINDOW_KEY => ['count', 'usual' => (string) OrderComplaintService::DEFAULT_WINDOW, 'min' => 1, 'max' => 10080, 'need' => true, 'when' => 'refund_active_status 1']],
            ],
            'stores' => [
                'may' => ['toggle_store_registration' => $switch, 'canceled_by_store' => $switch, 'store_review_reply' => $switch],
                'products' => [
                    'product_approval' => $switch,
                    'approve_new' => ['switch', 'in' => ['product_approval_datas', 'Add_new_product', 'int'], 'when' => 'product_approval 1'],
                    'approve_price' => ['switch', 'in' => ['product_approval_datas', 'Update_product_price', 'int'], 'when' => 'product_approval 1'],
                    'approve_choices' => ['switch', 'in' => ['product_approval_datas', 'Update_product_variation', 'int'], 'when' => 'product_approval 1'],
                    'approve_rest' => ['switch', 'in' => ['product_approval_datas', 'Update_anything_in_product_details', 'int'], 'when' => 'product_approval 1'],
                    'product_gallery' => $switch, 'access_all_products' => ['switch', 'when' => 'product_gallery 1'],
                ],
                'cash' => ['cash_in_hand_overflow_store' => $switch, 'cash_in_hand_overflow_store_amount' => ['money', 'min' => 1, 'need' => true, 'blank' => true, 'when' => 'cash_in_hand_overflow_store 1'], 'min_amount_to_pay_store' => ['money', 'blank' => true]],
            ],
            'customers' => [
                'account' => ['customer_verification' => $switch, 'guest_browse_status' => $switch, 'guest_checkout_status' => $switch, 'checkout_auth_sheet_status' => $switch, 'country_picker_status' => $on],
                'wallet' => ['wallet_status' => $switch, 'add_fund_status' => ['switch', 'when' => 'wallet_status 1'], 'wallet_add_refund' => ['switch', 'when' => 'wallet_status 1']],
                'friend' => ['ref_earning_status' => $switch, 'ref_earning_exchange_rate' => ['money', 'when' => 'ref_earning_status 1']],
                'first' => [
                    'new_customer_discount_status' => $switch,
                    'new_customer_discount_amount_type' => ['choice', 'usual' => 'percentage', 'of' => ['percentage', 'amount'], 'when' => 'new_customer_discount_status 1'],
                    'new_customer_discount_amount' => ['money', 'min' => 0.01, 'need' => true, 'when' => 'new_customer_discount_status 1'],
                    'new_customer_discount_amount_validity' => ['count', 'min' => 1, 'max' => 366, 'need' => true, 'when' => 'new_customer_discount_status 1'],
                    'new_customer_discount_validity_type' => ['choice', 'usual' => 'day', 'of' => ['day', 'month', 'year'], 'when' => 'new_customer_discount_status 1'],
                ],
                'points' => [
                    'loyalty_point_status' => $switch,
                    'loyalty_point_item_purchase_point' => ['decimal', 'max' => 10000, 'when' => 'loyalty_point_status 1'],
                    'loyalty_point_exchange_rate' => ['count', 'min' => 1, 'max' => 1000000, 'need' => true, 'when' => 'loyalty_point_status 1'],
                    'loyalty_point_minimum_point' => ['count', 'max' => 1000000, 'when' => 'loyalty_point_status 1'],
                ],
                'look' => ['ramadan_mode' => $switch, 'toggle_veg_non_veg' => $switch],
            ],
            'payouts' => [
                'how' => ['disbursement_type' => ['choice', 'usual' => 'manual', 'of' => ['manual', 'automated']]],
                'to_stores' => $payout('store'),
                'to_riders' => $payout('dm'),
            ],
            'careful' => [
                'closed' => ['maintenance_mode' => $switch],
                'models' => ['commission_business_model' => $on, 'subscription_business_model' => $on],
                'currency' => [
                    'currency' => ['list', 'usual' => 'EGP', 'of' => 'currencies'],
                    'currency_symbol_position' => ['choice', 'usual' => 'right', 'of' => ['left', 'right']],
                    'digit_after_decimal_point' => ['count', 'usual' => '2', 'max' => 3, 'need' => true],
                ],
                'time' => ['timeformat' => ['choice', 'usual' => '24', 'of' => ['12', '24']], 'timezone' => ['list', 'usual' => date_default_timezone_get(), 'of' => 'timezones']],
            ],
            'riders' => [
                'work' => [
                    'rider_business_model' => ['choice', 'usual' => 'employee', 'of' => ['employee', 'freelance']],
                    'toggle_dm_registration' => $switch, 'show_dm_earning' => $switch, 'dm_tips_status' => $switch,
                    'canceled_by_deliveryman' => $switch, 'dm_picture_upload_status' => $switch,
                ],
                'giving' => [
                    'smart_dispatch_status' => $on,
                    'dispatch_wave_size' => ['count', 'usual' => '2', 'min' => 1, 'max' => 10, 'need' => true, 'when' => 'smart_dispatch_status 1'],
                    'dispatch_offer_seconds' => ['count', 'usual' => '30', 'min' => 10, 'max' => 120, 'need' => true, 'when' => 'smart_dispatch_status 1'],
                    'dispatch_auto_decline_seconds' => ['count', 'usual' => '30', 'min' => 10, 'max' => 120, 'need' => true, 'when' => 'smart_dispatch_status 1'],
                    'dispatch_stack_detour_minutes' => ['count', 'usual' => '8', 'max' => 20, 'need' => true, 'when' => 'smart_dispatch_status 1'],
                    'dm_maximum_orders' => ['count', 'usual' => '1', 'min' => 1, 'max' => 100000, 'need' => true],
                ],
                'cash' => ['cash_in_hand_overflow_delivery_man' => $switch, 'dm_max_cash_in_hand' => ['money', 'min' => 1, 'need' => true, 'when' => 'cash_in_hand_overflow_delivery_man 1'], 'min_amount_to_pay_dm' => ['money', 'blank' => true]],
            ],
            'versions' => ['customer_app' => $app(''), 'store_app' => $app('_store'), 'rider_app' => $app('_deliveryman')],
        ] + ListsBook::book() + ConnectionsBook::book();
    }

    /** @return array<string, array<string, array>> card => key => description */
    public static function page(string $page): array
    {
        abort_unless(in_array($page, self::PAGES, true), 404);

        return self::book()[$page];
    }

    /** @return array<string, array> key => description, with the page it is on */
    public static function all(?string $page = null): array
    {
        $found = [];
        foreach ($page ? [$page => self::page($page)] : self::book() as $name => $cards) {
            foreach ($cards as $fields) {
                foreach ($fields as $key => $about) {
                    $found[$key] = $about + ['page' => $name];
                }
            }
        }

        return $found;
    }

    /** The settings that fit what is typed, in either language. @return array<int, array{key: string, page: string}> */
    public static function find(string $typed, int $most): array
    {
        $plain = fn (string $text) => strtr(preg_replace('/[\x{064B}-\x{0655}\x{0640}]/u', '', mb_strtolower($text)), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
        $words = preg_split('/\s+/', $plain(trim($typed)), -1, PREG_SPLIT_NO_EMPTY);
        $found = [];
        foreach ($words ? self::all() : [] as $key => $about) {
            $say = fn (string $word) => implode(' ', array_map(fn ($language) => trans()->has("admin.$word", $language, false) ? __("admin.$word", [], $language) : '', ['en', 'ar']));
            [$name, $rest] = [$plain($say("st_$key")), $plain(str_replace('_', ' ', $key) . ' ' . $say("st_{$key}_about"))];
            if (!array_filter($words, fn ($word) => !str_contains("$name $rest", $word))) {
                $found[] = ['key' => $key, 'page' => $about['page'], 'by' => count(array_filter($words, fn ($word) => !str_contains($name, $word)))];
            }
        }

        return collect($found)->sortBy('by')->take($most)->values()->all(); // by its name before by what is said about it
    }

    // ------------------------------------------------------------------ values

    /** What is saved now, as the form shows it: every value a text. */
    public static function values(string $page): array
    {
        $fields = self::all($page);
        $stored = self::stored(array_map(fn ($key) => $fields[$key]['in'][0] ?? $key, array_keys($fields)));

        return collect($fields)->map(fn ($about, $key) => self::shown($about, isset($about['at']) ? SettingPlaces::read($about['at'], $key) : $stored->get($about['in'][0] ?? $key)))->all();
    }

    /** One setting as it is now, for a page that depends on it. */
    public static function one(string $key): string
    {
        $about = self::all()[$key];

        return self::shown($about, isset($about['at']) ? SettingPlaces::read($about['at'], $key) : (self::stored([$about['in'][0] ?? $key])[$about['in'][0] ?? $key] ?? null));
    }

    private static function stored(array $keys): Collection
    {
        return BusinessSetting::withoutGlobalScopes()->whereIn('key', array_unique($keys))->pluck('value', 'key');
    }

    private static function shown(array $about, ?string $value): string
    {
        if (isset($about['in'])) {
            $value = json_decode((string) $value, true)[$about['in'][1]] ?? null;
        }
        if ($about[0] === 'show') {
            return Route::has($about['route']) ? route($about['route']) : '';
        }
        $value = trim((string) ($value ?? $about['usual'] ?? ''));

        return match ($about[0]) {
            'switch' => in_array($value, ['', '0'], true) ? '0' : '1',
            'choice' => in_array($value, $about['of'], true) ? $value : $about['usual'],
            'secret', 'keyfile', 'upload' => self::mask($about, $value),
            'place' => self::place((array) json_decode($value, true)),
            'time' => substr($value, 0, 5),
            'money', 'percent', 'decimal', 'count' => is_numeric($value) ? self::number($value) : '',
            default => $value === '' ? (string) ($about['usual'] ?? '') : $value,
        };
    }

    /** What may be seen of a key: that there is one, and its end. */
    private static function mask(array $about, string $value): string
    {
        if ($about[0] === 'keyfile' && $value !== '') {
            $file = json_decode($value, true);

            return trim('•••• ' . ($file['project_id'] ?? '') . ' ' . substr($file['private_key_id'] ?? '', -4));
        }

        return $value === '' ? '' : (mb_strlen($value) < 12 ? '••••' : '•••• ' . mb_substr($value, -4));
    }

    /** With as many digits as the map writes, so that a place nobody moved stays the same. */
    private static function place(array $at): string
    {
        return is_numeric($at['lat'] ?? null) && is_numeric($at['lng'] ?? null) ? sprintf('%.6F, %.6F', $at['lat'], $at['lng']) : '';
    }

    private static function number(string $value): string
    {
        return str_contains($value, '.') ? (rtrim(rtrim($value, '0'), '.') ?: '0') : $value;
    }

    /** The values of a list, each with its name. */
    public static function options(array $about, string $now): array
    {
        $options = match ($about['of']) {
            'countries' => collect(explode(' ', self::COUNTRIES))->mapWithKeys(fn ($code) => [$code => class_exists(\Locale::class) ? \Locale::getDisplayRegion("-$code", app()->getLocale()) : $code])->sort()->all(),
            'currencies' => DB::table('currencies')->orderBy('currency_code')->get()->mapWithKeys(fn ($row) => [$row->currency_code => trim($row->currency_code . ' · ' . ($row->country ?? ''), ' ·')])->all(),
            'timezones' => array_combine(timezone_identifiers_list(), timezone_identifiers_list()),
            default => collect($about['of'])->mapWithKeys(fn ($one) => [$one => __(($about['names'] ?? 'panel.day_') . $one)])->all(),
        };

        return $now === '' || isset($options[$now]) ? $options : [$now => $now] + $options;
    }

    // ------------------------------------------------------------------ saving

    /**
     * Saves what the person changed and nothing else: a value that somebody else changed meanwhile stays.
     *
     * @param  array  $asked  the values of the form; one that is not in it was not asked
     * @param  array  $was  the values the form was opened with
     * @return int how many were changed
     *
     * @throws SettingError
     */
    public static function save(string $page, array $asked, array $was, ?int $admin): int
    {
        $now = self::values($page);
        $new = [];
        foreach (self::all($page) as $key => $about) {
            if (!array_key_exists($key, $asked) || $about[0] === 'show') {
                continue;
            }
            if ($asked[$key] !== '' && $asked[$key] !== null && in_array($asked[$key], [$was[$key] ?? null, $now[$key]], true)) {
                continue; // an old value that would be refused today does not stop the others
            }
            $value = self::read($key, $about, $asked[$key], $now[$key]);
            if ($value instanceof UploadedFile || ($value !== null && $value !== $now[$key] && $value !== ($was[$key] ?? null))) {
                $new[$key] = $value;
            }
        }
        if (!$new) {
            return 0;
        }
        self::fits($page, $new + $now, $new);

        DB::transaction(function () use ($page, $new, $now, $admin) {
            $fields = self::all($page);
            foreach ($new as $key => $value) {
                $about = $fields[$key];
                self::put($key, $about, $value);
                self::note($admin, $key, $about[0] === 'image' ? null : $now[$key], match ($about[0]) {
                    'image' => null,
                    'upload' => '••••',
                    'secret', 'keyfile' => self::mask($about, $value), // a key is never written down
                    default => $value,
                });
            }
            self::complete($fields, $new);
            self::follow($new, $new + $now);
        });
        Cache::forget('business_settings_config_keys');
        Cache::forget('business_settings_all_data');
        if (($new['product_approval'] ?? null) === '0') {
            // What waited is approved, as nobody looks at it any more. After the answer: there can be many.
            dispatch(fn () => self::approveWaiting())->afterResponse();
        }

        return count($new);
    }

    /** One value as it is kept, or an error that says what to correct. Null: nothing was given and nothing changes. */
    private static function read(string $key, array $about, mixed $value, string $saved): string|UploadedFile|null
    {
        $name = __("admin.st_$key");
        $wrong = fn (string $why, array $with = []) => throw new SettingError(__("admin.st_wrong_$why", $with + ['name' => $name]), $key);
        if ($about[0] === 'image') {
            if (!$value instanceof UploadedFile) {
                return null;
            }

            return $value->isValid() && in_array($value->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true) && $value->getSize() <= 2 * 1024 * 1024 ? $value : $wrong('image');
        }
        if ($about[0] === 'upload') {
            if (!$value instanceof UploadedFile) {
                return null;
            }

            return $value->isValid() && $value->getSize() <= 20 * 1024 && str_contains((string) file_get_contents($value->getRealPath()), 'PRIVATE KEY') ? $value : $wrong('keyfile');
        }
        if (in_array($about[0], ['secret', 'keyfile'], true)) {
            $gone = $value === self::REMOVE;
            $value = $gone ? '' : (is_scalar($value) || $value === null ? trim((string) $value) : $wrong('value'));
            if ($value === '') {
                return ($about['need'] ?? false) && ($gone || $saved === '') ? $wrong('empty') : ($gone ? '' : null);
            }
            if (mb_strlen($value) > ($about['max'] ?? 500)) {
                $wrong('long', ['most' => $about['max'] ?? 500]);
            }
            if ($about[0] === 'keyfile') {
                $file = json_decode($value, true);
                if (($file['type'] ?? null) !== 'service_account' || empty($file['project_id']) || empty($file['client_email']) || !str_contains($file['private_key'] ?? '', 'PRIVATE KEY')) {
                    $wrong('service');
                }
            }

            return $value;
        }
        $value = is_scalar($value) || $value === null ? trim((string) $value) : $wrong('value');
        if ($about[0] === 'switch') {
            return $value === '1' ? '1' : '0';
        }
        if ($value === '' && ($about['need'] ?? in_array($about[0], ['choice', 'list', 'place'], true))) {
            $wrong('empty');
        }
        if ($value === '') {
            return '';
        }
        switch ($about[0]) {
            case 'money': case 'percent': case 'decimal': case 'count':
                $value = str_replace(',', '.', $value);
                [$least, $most] = [$about['min'] ?? 0, $about['max'] ?? ($about[0] === 'percent' ? 100 : 1000000)];
                if (!preg_match($about[0] === 'count' ? '/^\d{1,9}$/' : '/^\d{1,9}(\.\d{1,3})?$/', $value) || $value < $least || $value > $most) {
                    $wrong($about[0] === 'count' ? 'count' : 'number', ['least' => number_format($least, $least < 1 && $least > 0 ? 2 : 0), 'most' => number_format($most)]);
                }

                return $about[0] === 'count' ? (string) (int) $value : self::number(preg_replace('/^0+(?=\d)/', '', $value));
            case 'choice':
                return in_array($value, $about['of'], true) ? $value : $wrong('value');
            case 'list':
                return isset(self::options($about, '')[$value]) || $value === (self::values($about['page'])[$key]) ? $value : $wrong('value');
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : $wrong('email');
            case 'phone':
                return preg_match('/^\+?[\d\s()\-]{3,20}$/', $value) ? $value : $wrong('phone');
            case 'url':
                return filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value) && mb_strlen($value) <= 500 ? $value : $wrong('url');
            case 'door':
                return preg_match('/^[a-zA-Z0-9_-]{3,60}$/', $value) ? $value : $wrong('door');
            case 'version':
                return preg_match('/^\d{1,4}(\.\d{1,4}){0,3}$/', $value) ? $value : $wrong('version');
            case 'time':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $wrong('time');
            case 'place':
                $at = array_map('trim', explode(',', $value));
                if (count($at) !== 2 || !is_numeric($at[0]) || !is_numeric($at[1]) || abs($at[0]) > 90 || abs($at[1]) > 180) {
                    $wrong('place');
                }

                return self::place(['lat' => $at[0], 'lng' => $at[1]]);
        }
        if (mb_strlen($value) > ($about['max'] ?? 191)) {
            $wrong('long', ['most' => $about['max'] ?? 191]);
        }
        if (isset($about['has']) && !str_contains($value, $about['has'])) {
            $wrong('has', ['word' => $about['has']]);
        }

        return $value;
    }

    /** Settings that only make sense together. */
    private static function fits(string $page, array $all, array $new): void
    {
        $wrong = fn (string $why, string $key, array $with = []) => throw new SettingError(__("admin.st_together_$why", $with), $key);
        if (in_array($page, ConnectionsBook::PAGES, true) && $why = ConnectionsBook::wrong($page, $all, $new)) {
            $wrong(...$why);
        }
        if (($new['noon_status'] ?? null) === '1' && ($known = Helpers::getPaymentGatewaySupportedCurrencies('noon')) && !isset($known[$currency = self::one('currency')])) {
            $wrong('currency', 'noon_status', ['gateway' => 'Noon', 'currency' => $currency]);
        }
        if ($page === 'orders' && !$all['home_delivery_status'] && !$all['takeaway_status']) {
            $wrong('ways', 'home_delivery_status');
        }
        if ($page === 'stores' && $all['product_approval'] && !array_filter([$all['approve_new'], $all['approve_price'], $all['approve_choices'], $all['approve_rest']])) {
            $wrong('approve', 'product_approval');
        }
        if ($page === 'customers' && $all['new_customer_discount_status'] && $all['new_customer_discount_amount_type'] === 'percentage' && $all['new_customer_discount_amount'] > 100) {
            $wrong('percent', 'new_customer_discount_amount');
        }
        if (isset($new['commission_business_model']) || isset($new['subscription_business_model'])) {
            if (!$all['commission_business_model'] && !$all['subscription_business_model']) {
                $wrong('models', 'commission_business_model');
            }
            if (!$all['subscription_business_model'] && ($many = StoreSubscription::where('status', 1)->distinct()->count('store_id'))) {
                $wrong('subscribers', 'subscription_business_model', ['count' => $many]);
            }
        }
        if (isset($new['currency']) && ($gateway = Helpers::checkCurrency($new['currency'])) !== true) {
            $wrong('currency', 'currency', ['gateway' => ucfirst(str_replace('_', ' ', $gateway)), 'currency' => $new['currency']]);
        }
    }

    private static function put(string $key, array $about, string|UploadedFile $value): void
    {
        if ($value instanceof UploadedFile && $about[0] === 'upload') {
            $value = Helpers::upload('apple-login/', 'p8', $value);
        }
        if ($about[0] === 'image') {
            $folder = ($about['folder'] ?? 'business') . '/';
            $old = isset($about['at']) ? SettingPlaces::read($about['at'], $key) : (self::stored([$key])[$key] ?? null);
            $value = $old ? Helpers::update($folder, $old, 'png', $value) : Helpers::upload($folder, 'png', $value);
        }
        if (isset($about['at'])) {
            SettingPlaces::write($about['at'], $key, $value);

            return;
        }
        if ($about[0] === 'image') {
            // the name of the file is kept
        } elseif ($about[0] === 'place') {
            [$latitude, $longitude] = explode(', ', $value);
            $value = json_encode(['lat' => $latitude, 'lng' => $longitude]);
        } elseif (isset($about['in'])) {
            [$key, $part, $form] = $about['in'];
            $value = json_encode([$part => $form === 'int' ? (int) $value : $value] + (json_decode((string) (self::stored([$key])[$key] ?? ''), true) ?: []));
        } elseif ($value === '') {
            $value = in_array($about[0], ['money', 'percent', 'decimal', 'count'], true) && !($about['blank'] ?? false) ? '0' : null;
        }
        Helpers::businessUpdateOrInsert(['key' => $key], ['value' => $value]);
    }

    /** The parts that nobody filled in, for settings that are read all at once. */
    private static function complete(array $fields, array $new): void
    {
        $whole = fn (array $about) => $about['in'][0] ?? implode(' ', array_slice($about['at'] ?? [], 0, -1));
        $touched = array_map($whole, array_intersect_key($fields, $new));
        if (isset($new['sms_gateway'])) {
            $touched[] = "gateway sms_config $new[sms_gateway]";
        }
        foreach ($fields as $key => $about) {
            $place = $whole($about);
            if (isset($new[$key]) || !in_array($place, $touched, true) || !(in_array($place, ConnectionsBook::WHOLE, true) || str_starts_with($place, 'gateway sms_config'))) {
                continue;
            }
            $kept = isset($about['at']) ? SettingPlaces::read($about['at'], $key) : (json_decode((string) (self::stored([$place])[$place] ?? ''), true) ?: [])[$about['in'][1]] ?? null;
            if ($kept === null) {
                self::put($key, $about, (string) ($about['usual'] ?? ($about[0] === 'switch' ? '0' : '')));
            }
        }
    }

    /** What has to change with a setting. */
    private static function follow(array $new, array $all): void
    {
        if (($new['social_login_status'] ?? null) === '0') {
            foreach (['google', 'facebook', 'apple'] as $who) {
                Helpers::businessUpdateOrInsert(['key' => "{$who}_login_status"], ['value' => '0']);
            }
        }
        if (isset($new['local_storage'])) {
            Helpers::businessUpdateOrInsert(['key' => '3rd_party_storage'], ['value' => $new['local_storage'] === '1' ? '0' : '1']);
        }
        if (isset($new['fcm_projectId'])) {
            Helpers::businessUpdateOrInsert(['key' => 'fcm_project_id'], ['value' => $new['fcm_projectId']]);
        }
        if (array_filter(array_keys($new), fn ($key) => str_starts_with($key, 'fcm_'))) {
            FirebaseWorker::write();
        }
        // Places that work out an order look at the amount alone, without asking whether free delivery is on.
        if (array_intersect(['admin_free_delivery_status', 'admin_free_delivery_option', 'free_delivery_over'], array_keys($new))) {
            [$on, $option] = [$all['admin_free_delivery_status'], $all['admin_free_delivery_option']];
            $byAmount = $on && $option === 'free_delivery_by_order_amount';
            if ($byAmount && $all['free_delivery_over'] === '') {
                throw new SettingError(__('admin.st_wrong_empty', ['name' => __('admin.st_free_delivery_over')]), 'free_delivery_over');
            }
            Helpers::businessUpdateOrInsert(['key' => 'admin_free_delivery_option'], ['value' => $on ? $option : null]);
            Helpers::businessUpdateOrInsert(['key' => 'free_delivery_over'], ['value' => $byAmount ? $all['free_delivery_over'] : null]);
        }
        if (($new['commission_business_model'] ?? null) === '0') {
            Store::withoutGlobalScopes()->where('store_business_model', 'commission')->update(['store_business_model' => 'unsubscribed', 'status' => 0]);
        }
        if (($new['subscription_business_model'] ?? null) === '0') {
            Store::withoutGlobalScopes()->update(['store_business_model' => 'commission']);
        }
    }

    private static function approveWaiting(): void
    {
        foreach (ApprovalDesk::waiting()->pluck('id') as $id) {
            try {
                ItemApproval::approve($id);
            } catch (\Throwable $error) {
                report($error); // the others go on; this one stays on the page of new products
            }
        }
    }

    // ----------------------------------------------------------- who changed what

    public static function note(?int $admin, string $key, ?string $old, ?string $new): void
    {
        if (Schema::hasTable('setting_changes')) { // it comes with this version's migration
            DB::table('setting_changes')->insert(['admin_id' => $admin, 'key' => $key, 'old' => $old, 'new' => $new, 'created_at' => now()]);
        }
    }

    /** The last changes of something that is not one setting, such as an account for transfers. */
    public static function notes(string $key, int $most = 20): Collection
    {
        return !Schema::hasTable('setting_changes') ? collect() : DB::table('setting_changes')->leftJoin('admins', 'admins.id', '=', 'setting_changes.admin_id')->where('key', $key)
            ->orderByDesc('setting_changes.id')->limit($most)->get(['setting_changes.*', 'f_name', 'l_name'])
            ->map(fn ($row) => (object) ['who' => trim("$row->f_name $row->l_name"), 'at' => \Illuminate\Support\Carbon::parse($row->created_at), 'old' => $row->old, 'new' => $row->new]);
    }

    /** The last changes on a page: who, when, which setting, from what to what. */
    public static function changes(string $page, int $most = 10): Collection
    {
        if (!Schema::hasTable('setting_changes')) {
            return collect();
        }
        $fields = self::all($page);

        return DB::table('setting_changes')->leftJoin('admins', 'admins.id', '=', 'setting_changes.admin_id')->whereIn('key', array_keys($fields))
            ->orderByDesc('setting_changes.id')->limit($most)->get(['setting_changes.*', 'f_name', 'l_name'])
            ->map(fn ($row) => (object) [
                'who' => trim("$row->f_name $row->l_name"), 'at' => \Illuminate\Support\Carbon::parse($row->created_at), 'key' => $row->key,
                'old' => self::say($fields[$row->key], $row->key, $row->old), 'new' => self::say($fields[$row->key], $row->key, $row->new),
            ]);
    }

    /** A value in words. */
    public static function say(array $about, string $key, ?string $value): string
    {
        return match (true) {
            $about[0] === 'image' => __('admin.st_new_picture'),
            $value === null || $value === '' => __('admin.st_nothing'),
            $about[0] === 'switch' => __($value === '1' ? 'admin.st_on' : 'admin.st_off'),
            $about[0] === 'choice' => __("admin.st_{$key}_$value"),
            $about[0] === 'percent' => "$value%",
            is_array($about['of'] ?? null) => __(($about['names'] ?? 'panel.day_') . $value),
            default => \Illuminate\Support\Str::limit($value, 60),
        };
    }
}
