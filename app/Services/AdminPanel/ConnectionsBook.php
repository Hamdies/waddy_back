<?php

namespace App\Services\AdminPanel;

/**
 * The part of SettingsBook with keys and doors (AD-8 part 2): payment, sign-in, codes, mail and the services Waddy is connected to.
 * Every one of these pages is saved with the password. A "secret" never goes back to the browser: only its last characters do.
 */
class ConnectionsBook
{
    public const PAGES = ['cards', 'signin', 'doors', 'codes', 'mail', 'maps', 'firebase', 'social', 'robots', 'files', 'meta', 'live'];

    /** The services that can send a code by SMS, in the order in which SMS_module looks for one that is on. */
    public const SMS = ['twilio', 'nexmo', '2factor', 'msg91', 'alphanet_sms', 'akedly'];

    /** Settings that are read all at once: a part that is missing breaks the others, so the missing ones are written too. */
    public const WHOLE = ['mail_config', 's3_credential', 'recaptcha', 'meta_capi', 'fcm_credentials', 'gateway payment_config noon', 'list social_login google', 'list social_login facebook', 'list apple_login apple'];

    /** 'at' => where it is kept when that is not a setting of its own (SettingPlaces). The rest as in SettingsBook. */
    public static function book(): array
    {
        $switch = ['switch'];
        $noon = fn (string $part, array $about) => $about + ['at' => ['gateway', 'payment_config', 'noon', $part]];
        $noonOn = ['need' => true, 'when' => 'noon_status 1'];
        $sms = fn (string $service, string $part, array $about = ['text', 'need' => true]) => $about + ['when' => "sms_gateway $service", 'at' => ['gateway', 'sms_config', $service, $part]];
        $words = ['text', 'max' => 300, 'need' => true, 'has' => '#OTP#', 'usual' => 'Your code is #OTP#'];
        $secret = ['secret', 'need' => true];
        $mail = fn (string $part, array $about) => $about + ['in' => ['mail_config', $part, 'string'], 'when' => 'mail_status 1'];
        $web = fn (string $part, array $about = ['text', 'max' => 300]) => $about + ['in' => ['fcm_credentials', $part, 'string']];
        $login = fn (string $list, string $who, string $part, array $about = ['text', 'max' => 300]) => $about + ['at' => ['list', $list, $who, $part], 'when' => "{$who}_status 1"];
        $files = fn (string $part, array $about = ['text', 'need' => true]) => $about + ['in' => ['s3_credential', $part, 'string'], 'when' => 'local_storage 0'];
        $door = fn (string $type) => ['door', 'max' => 60, 'need' => true, 'at' => ['data', "login_$type"]];

        return [
            'cards' => [
                'online' => ['digital_payment' => ['switch', 'in' => ['digital_payment', 'status', 'string']], 'offline_payment_status' => $switch],
                'noon' => [
                    'noon_status' => $noon('status', $switch),
                    'noon_mode' => $noon('mode', ['choice', 'usual' => 'test', 'of' => ['live', 'test'], 'when' => 'noon_status 1']),
                    'noon_region' => $noon('region', ['choice', 'usual' => 'eg', 'of' => ['eg', 'sa', 'global'], 'when' => 'noon_status 1']),
                    'noon_business_identifier' => $noon('business_identifier', ['text'] + $noonOn),
                    'noon_application_identifier' => $noon('application_identifier', ['text'] + $noonOn),
                    'noon_application_key' => $noon('application_key', ['secret'] + $noonOn),
                    'noon_order_category' => $noon('order_category', ['text'] + $noonOn),
                    'noon_webhook_key_id' => $noon('webhook_key_id', ['text'] + $noonOn),
                    'noon_webhook_secret' => $noon('webhook_secret', ['secret'] + $noonOn),
                    'noon_webhook' => ['show', 'route' => 'noon.webhook', 'when' => 'noon_status 1'],
                ],
                'noon_look' => [
                    'noon_title' => ['text', 'max' => 60, 'at' => ['look', 'noon', 'gateway_title']],
                    'noon_logo' => ['image', 'ratio' => '3 / 1', 'folder' => 'payment_modules/gateway_image', 'at' => ['look', 'noon', 'gateway_image']],
                    'noon_card_refund_enabled' => $noon('card_refund_enabled', $switch),
                ],
            ],
            'signin' => [
                'signin' => [
                    'manual_login_status' => $switch, 'otp_login_status' => $switch, 'social_login_status' => $switch,
                    'google_login_status' => ['switch', 'when' => 'social_login_status 1'], 'facebook_login_status' => ['switch', 'when' => 'social_login_status 1'], 'apple_login_status' => ['switch', 'when' => 'social_login_status 1'],
                ],
                'checks' => ['phone_verification_status' => $switch, 'email_verification_status' => $switch],
            ],
            'doors' => [
                'doors_team' => ['admin_login_url' => $door('admin'), 'admin_employee_login_url' => $door('admin_employee')],
                'doors_stores' => ['store_login_url' => $door('store'), 'store_employee_login_url' => $door('store_employee')],
            ],
            'codes' => [
                'code_firebase' => ['firebase_otp_verification' => $switch, 'firebase_web_api_key' => ['secret', 'need' => true, 'when' => 'firebase_otp_verification 1']],
                'code_sms' => [
                    'sms_gateway' => ['list', 'usual' => 'none', 'of' => ['none', ...self::SMS], 'names' => 'admin.st_sms_gateway_', 'at' => ['sms']],
                    'sms_twilio_sid' => $sms('twilio', 'sid'), 'sms_twilio_token' => $sms('twilio', 'token', $secret), 'sms_twilio_messaging_service_sid' => $sms('twilio', 'messaging_service_sid'),
                    'sms_twilio_from' => $sms('twilio', 'from', ['text']), 'sms_twilio_otp_template' => $sms('twilio', 'otp_template', $words),
                    'sms_nexmo_api_key' => $sms('nexmo', 'api_key'), 'sms_nexmo_api_secret' => $sms('nexmo', 'api_secret', $secret), 'sms_nexmo_from' => $sms('nexmo', 'from'), 'sms_nexmo_otp_template' => $sms('nexmo', 'otp_template', $words),
                    'sms_2factor_api_key' => $sms('2factor', 'api_key', $secret), 'sms_2factor_otp_template' => $sms('2factor', 'otp_template', $words),
                    'sms_msg91_auth_key' => $sms('msg91', 'auth_key', $secret), 'sms_msg91_template_id' => $sms('msg91', 'template_id'),
                    'sms_alphanet_sms_api_key' => $sms('alphanet_sms', 'api_key', $secret), 'sms_alphanet_sms_sender_id' => $sms('alphanet_sms', 'sender_id', ['text']), 'sms_alphanet_sms_otp_template' => $sms('alphanet_sms', 'otp_template', $words),
                    'sms_akedly_api_key' => $sms('akedly', 'api_key', $secret), 'sms_akedly_pipeline_id' => $sms('akedly', 'pipeline_id'),
                ],
            ],
            'mail' => [
                'mail_server' => [
                    'mail_status' => ['switch', 'usual' => '1', 'in' => ['mail_config', 'status', 'string']],
                    'mail_host' => $mail('host', ['text', 'need' => true]), 'mail_port' => $mail('port', ['count', 'usual' => '587', 'min' => 1, 'max' => 65535, 'need' => true]),
                    'mail_encryption' => $mail('encryption', ['choice', 'usual' => 'tls', 'of' => ['tls', 'ssl', 'none']]), 'mail_driver' => $mail('driver', ['text', 'usual' => 'smtp', 'max' => 20, 'need' => true]),
                    'mail_username' => $mail('username', ['text']), 'mail_password' => $mail('password', ['secret']),
                ],
                'mail_from' => ['mail_name' => $mail('name', ['text', 'need' => true]), 'mail_email_id' => $mail('email_id', ['email', 'need' => true])],
            ],
            'maps' => ['maps' => ['map_api_key' => ['secret'], 'map_api_key_server' => ['secret']]],
            'firebase' => [
                'firebase_server' => ['push_notification_service_file_content' => ['keyfile', 'max' => 10000]],
                'firebase_web' => [
                    'fcm_apiKey' => $web('apiKey', ['secret']), 'fcm_projectId' => $web('projectId'), 'fcm_authDomain' => $web('authDomain'), 'fcm_storageBucket' => $web('storageBucket'),
                    'fcm_messagingSenderId' => $web('messagingSenderId'), 'fcm_appId' => $web('appId'), 'fcm_measurementId' => $web('measurementId'),
                ],
            ],
            'social' => [
                'google' => ['google_status' => ['switch', 'at' => ['list', 'social_login', 'google', 'status']], 'google_client_id' => $login('social_login', 'google', 'client_id'), 'google_client_secret' => $login('social_login', 'google', 'client_secret', ['secret'])],
                'apple' => [
                    'apple_status' => ['switch', 'at' => ['list', 'apple_login', 'apple', 'status']],
                    'apple_client_id' => $login('apple_login', 'apple', 'client_id'), 'apple_client_id_app' => $login('apple_login', 'apple', 'client_id_app'),
                    'apple_team_id' => $login('apple_login', 'apple', 'team_id'), 'apple_key_id' => $login('apple_login', 'apple', 'key_id'), 'apple_service_file' => $login('apple_login', 'apple', 'service_file', ['upload']),
                    'apple_client_secret' => $login('apple_login', 'apple', 'client_secret', ['secret', 'max' => 2000]),
                    'apple_redirect_url_flutter' => $login('apple_login', 'apple', 'redirect_url_flutter', ['url']), 'apple_redirect_url_react' => $login('apple_login', 'apple', 'redirect_url_react', ['url']),
                ],
                'facebook' => ['facebook_status' => ['switch', 'at' => ['list', 'social_login', 'facebook', 'status']], 'facebook_client_id' => $login('social_login', 'facebook', 'client_id'), 'facebook_client_secret' => $login('social_login', 'facebook', 'client_secret', ['secret'])],
            ],
            'robots' => ['robots' => [
                'robots_status' => ['switch', 'in' => ['recaptcha', 'status', 'string']],
                'robots_site_key' => ['text', 'need' => true, 'in' => ['recaptcha', 'site_key', 'string'], 'when' => 'robots_status 1'], 'robots_secret_key' => $secret + ['in' => ['recaptcha', 'secret_key', 'string'], 'when' => 'robots_status 1'],
            ]],
            'files' => ['files' => [
                'local_storage' => ['choice', 'usual' => '1', 'of' => ['1', '0']],
                's3_key' => $files('key'), 's3_secret' => $files('secret', $secret), 's3_region' => $files('region'), 's3_bucket' => $files('bucket'), 's3_url' => $files('url', ['url', 'need' => true]), 's3_end_point' => $files('end_point', ['url', 'need' => true]),
            ]],
            'meta' => ['meta' => [
                'meta_status' => ['switch', 'usual' => config('services.meta_capi.enabled') ? '1' : '0', 'in' => ['meta_capi', 'status', 'string']],
                'meta_dataset_id' => ['text', 'max' => 40, 'in' => ['meta_capi', 'dataset_id', 'string'], 'when' => 'meta_status 1'], 'meta_access_token' => ['secret', 'max' => 1000, 'in' => ['meta_capi', 'access_token', 'string'], 'when' => 'meta_status 1'],
            ]],
            'live' => ['live' => [
                'websocket_status' => $switch, 'websocket_url' => ['text', 'max' => 300, 'need' => true, 'when' => 'websocket_status 1'], 'websocket_port' => ['count', 'usual' => '6001', 'min' => 1, 'max' => 65535, 'need' => true, 'when' => 'websocket_status 1'],
            ]],
        ];
    }

    /** What else has to be right before a page is saved. Each: the text of admin.st_together_ and the setting it is about. @return array{0: string, 1: string}|null */
    public static function wrong(string $page, array $all, array $new): ?array
    {
        $now = fn (string $key) => (string) SettingsBook::one($key);
        $changed = fn (string ...$keys) => (bool) array_intersect($keys, array_keys($new));
        $code = fn (array $values) => ($values['sms_gateway'] ?? $now('sms_gateway')) !== 'none' || ($values['firebase_otp_verification'] ?? $now('firebase_otp_verification')) === '1';

        return match ($page) {
            'cards' => match (true) {
                $changed('digital_payment', 'noon_status') && $all['digital_payment'] === '1' && $all['noon_status'] !== '1' => ['cards', 'noon_status'],
                $changed('offline_payment_status') && $all['offline_payment_status'] === '1' && !\App\Models\OfflinePaymentMethod::where('status', 1)->exists() => ['transfers', 'offline_payment_status'],
                default => null,
            },
            'signin' => match (true) {
                $all['manual_login_status'] !== '1' && $all['otp_login_status'] !== '1' && $all['social_login_status'] !== '1' => ['signin', 'manual_login_status'],
                $all['otp_login_status'] === '1' && !$code([]) => ['signin_codes', 'otp_login_status'],
                $all['social_login_status'] === '1' && $all['google_login_status'] !== '1' && $all['facebook_login_status'] !== '1' && $all['apple_login_status'] !== '1' => ['signin_social', 'google_login_status'],
                $all['manual_login_status'] !== '1' && $all['otp_login_status'] !== '1' && $all['google_login_status'] !== '1' && $all['facebook_login_status'] !== '1' => ['signin_android', 'google_login_status'],
                $all['social_login_status'] === '1' && ($none = collect(['google', 'facebook', 'apple'])->first(fn ($who) => $all["{$who}_login_status"] === '1' && $now("{$who}_status") !== '1')) !== null => ["signin_$none", "{$none}_login_status"],
                $all['phone_verification_status'] === '1' && !$code([]) => ['signin_codes', 'phone_verification_status'],
                $all['email_verification_status'] === '1' && $now('mail_status') !== '1' => ['signin_mail', 'email_verification_status'],
                default => null,
            },
            'doors' => count(array_unique(array_map('mb_strtolower', $all))) < count($all) ? ['doors', array_key_first($new)] : null,
            'codes' => !$code($all) && ($now('otp_login_status') === '1' || $now('phone_verification_status') === '1') ? ['codes', 'sms_gateway'] : null,
            'mail' => $all['mail_status'] !== '1' && $now('email_verification_status') === '1' ? ['mail', 'mail_status'] : null,
            'social' => ($used = collect(['google', 'facebook', 'apple'])->first(fn ($who) => ($new["{$who}_status"] ?? null) === '0' && $now('social_login_status') === '1' && $now("{$who}_login_status") === '1')) ? ['social', "{$used}_status"] : null,
            'firebase' => isset($new['push_notification_service_file_content']) && $new['push_notification_service_file_content'] !== '' && $all['fcm_projectId'] !== '' && json_decode($new['push_notification_service_file_content'], true)['project_id'] !== $all['fcm_projectId'] ? ['firebase', 'push_notification_service_file_content'] : null,
            default => null,
        };
    }
}
