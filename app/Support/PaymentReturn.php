<?php

namespace App\Support;

/** Where a customer may be sent after paying: our own site and nowhere else (AU-09). */
class PaymentReturn
{
    public static function safe(mixed $url): ?string
    {
        if (!is_string($url) || $url === '' || preg_match('/[\s\\\\\x00-\x1f]/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        $ours = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        return $parts && !isset($parts['user']) && $ours !== ''
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && strtolower($parts['host'] ?? '') === $ours ? $url : null;
    }
}
