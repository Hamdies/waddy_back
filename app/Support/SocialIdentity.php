<?php

namespace App\Support;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Http;

/**
 * Who a Google or Facebook token belongs to, and whether it was given to us
 * (AU-12). A valid token isn't enough: any other app or site the customer signs
 * in to gets one too, and could use it here to enter their account.
 */
class SocialIdentity
{
    /** Switched on in the admin, as a whole and for this provider. */
    public static function enabled(?string $medium): bool
    {
        $keys = ['social_login_status', $medium . '_login_status'];
        $on = BusinessSetting::whereIn('key', $keys)->pluck('value', 'key');

        return collect($keys)->every(fn ($key) => ($on[$key] ?? 0) == 1);
    }

    /**
     * The provider's own account data (always with an email and an id), or null
     * when the token is wrong, belongs to someone else, or was issued to
     * another app.
     */
    public static function fetch(string $medium, string $token, string $uniqueId, bool $isIdToken): ?array
    {
        $data = match ($medium) {
            'google' => self::google($token, $isIdToken),
            'facebook' => self::facebook($token, $uniqueId),
            default => null,
        };

        return empty($data['email']) || empty($data['id'] ?? $data['sub'] ?? null) ? null : $data;
    }

    private static function google(string $token, bool $isIdToken): ?array
    {
        $info = self::get('https://www.googleapis.com/oauth2/v3/tokeninfo', [$isIdToken ? 'id_token' : 'access_token' => $token]);
        $verified = filter_var($info['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$verified || !self::isOurGoogleApp($info['aud'] ?? null)) {
            return null;
        }
        if ($isIdToken) {
            return $info;
        }

        // An access token's info has no name in it; the profile does.
        $profile = self::get('https://www.googleapis.com/oauth2/v3/userinfo', ['access_token' => $token]);

        return ($profile['sub'] ?? null) === ($info['sub'] ?? false) ? $profile : null;
    }

    /**
     * Android, iOS and web have a client id each. Ids of one Google project
     * start with the same number, so the one saved in the admin covers them.
     */
    private static function isOurGoogleApp(?string $audience): bool
    {
        $ours = self::project(self::credentials('google')['client_id'] ?? null);

        return $ours !== null && $ours === self::project($audience);
    }

    private static function project(?string $clientId): ?string
    {
        return preg_match('/^(\d+)-[\w-]+\.apps\.googleusercontent\.com$/', trim((string) $clientId), $match) ? $match[1] : null;
    }

    private static function facebook(string $token, string $uniqueId): ?array
    {
        $ours = self::credentials('facebook');
        if (empty($ours['client_id']) || empty($ours['client_secret']) || !ctype_digit($uniqueId)) {
            return null;
        }
        $check = self::get('https://graph.facebook.com/debug_token', [
            'input_token' => $token,
            'access_token' => $ours['client_id'] . '|' . $ours['client_secret'],
        ])['data'] ?? [];
        if (($check['is_valid'] ?? false) !== true
            || (string) ($check['app_id'] ?? '') !== (string) $ours['client_id']
            || (string) ($check['user_id'] ?? '') !== $uniqueId) {
            return null;
        }

        return self::get('https://graph.facebook.com/' . $uniqueId, ['access_token' => $token, 'fields' => 'id,name,email']);
    }

    private static function credentials(string $medium): array
    {
        $saved = json_decode((string) BusinessSetting::where('key', 'social_login')->value('value'), true);

        return collect($saved ?: [])->firstWhere('login_medium', $medium) ?? [];
    }

    private static function get(string $url, array $query): array
    {
        $response = Http::timeout(10)->get($url, $query);

        return $response->successful() ? (array) $response->json() : [];
    }
}
