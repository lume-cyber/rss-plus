<?php

namespace App\Rss;

final class ArticleIdentity
{
    private const TRACKING = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id',
        'gclid', 'fbclid', 'msclkid', 'mc_cid', 'mc_eid',
    ];

    /** Comparison only. Never save the normalized URL or replace a publisher GUID. */
    public static function key(string $url, string $title, int|string $published): ?string
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        if ($title === '' || !ctype_digit((string) $published) || (int) $published <= 1000) {
            return null;
        }

        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])
            || isset($parts['user']) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return null;
        }

        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;
        if ($port === ($scheme === 'https' ? 443 : 80)) {
            $port = null;
        }

        // Keep repeated keys, their order, empty values, and the original escaping.
        $query = [];
        if (isset($parts['query'])) {
            $bbc = in_array($host, ['bbc.com', 'www.bbc.com', 'bbc.co.uk', 'www.bbc.co.uk'], true);
            foreach (explode('&', $parts['query']) as $pair) {
                $name = rawurldecode(explode('=', $pair, 2)[0]);
                if (in_array($name, self::TRACKING, true)
                    || ($bbc && in_array($name, ['at_medium', 'at_campaign'], true))) {
                    continue;
                }
                $query[] = $pair;
            }
        }

        return hash('sha256', serialize([
            $scheme, $host, $port, $parts['path'] ?? '/', $query, $parts['fragment'] ?? null,
            mb_strtolower($title, 'UTF-8'), (int) $published,
        ]), true);
    }
}
