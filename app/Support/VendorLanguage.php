<?php

namespace App\Support;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cookie;

/**
 * The language of the store dashboard. It lives in the session; a cookie
 * keeps it for the next sign-in, which would otherwise start in the
 * platform's own language. The cookie also says that a store works in this
 * browser.
 */
class VendorLanguage
{
    private const COOKIE = 'store_language';

    /** @return array<string, string> code => direction */
    public static function all(): array
    {
        $languages = json_decode(BusinessSetting::where('key', 'system_language')->value('value') ?? '[]', true) ?: [];

        return array_column(array_filter($languages, fn ($one) => $one['status'] ?? 0), 'direction', 'code');
    }

    public static function choose(string $code): void
    {
        $direction = self::all()[$code] ?? null;
        if ($direction) {
            session(['vendor_local' => $code, 'vendor_site_direction' => $direction]);
            self::keep();
        }
    }

    /** After a session ended: the language it had. */
    public static function restore(): void
    {
        if (!session()->has('vendor_local') && self::known()) {
            self::choose((string) request()->cookie(self::COOKIE));
        }
    }

    public static function keep(): void
    {
        Cookie::queue(self::COOKIE, session('vendor_local') ?? app()->getLocale(), 60 * 24 * 400);
    }

    /** Whether someone of a store has signed in here before. */
    public static function known(): bool
    {
        return is_string(request()->cookie(self::COOKIE));
    }
}
