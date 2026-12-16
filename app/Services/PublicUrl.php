<?php

namespace App\Services;

/** Detects URLs that email recipients can't reach (localhost, private networks). */
class PublicUrl
{
    public static function isPrivate(?string $url): bool
    {
        $host = strtolower((string) parse_url(trim((string) $url), PHP_URL_HOST));
        if ($host === '') {
            return false; // relative or merge-tag URL: not an absolute address
        }
        $host = trim($host, '[]');

        if (in_array($host, ['localhost', '0.0.0.0', '::1'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test') || str_ends_with($host, '.localhost')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }

    /** Image addresses in an email's HTML that recipients won't be able to load. */
    public static function privateImages(?string $html): array
    {
        preg_match_all('~<img\b[^>]*?\bsrc\s*=\s*(["\'])(.*?)\1~is', (string) $html, $m);

        return array_values(array_unique(array_filter(
            array_map(fn ($u) => html_entity_decode($u, ENT_QUOTES | ENT_HTML5), $m[2] ?? []),
            fn ($u) => static::isPrivate($u)
        )));
    }
}
