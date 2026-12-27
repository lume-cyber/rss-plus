<?php

namespace App\Rss\Http;

use App\Rss\FeedFetchException;
use Symfony\Component\HttpFoundation\IpUtils;

final class PublicDestination
{
    public function __construct(private DnsResolver $dns)
    {
    }

    public function validatedHost(#[\SensitiveParameter] string $url): string
    {
        if (strlen($url) > 8192 || str_contains($url, '\\')
            || preg_match('/[\x00-\x20\x7f]|%(?![a-f0-9]{2})/i', $url)
            || !filter_var($url, FILTER_VALIDATE_URL)
            || !preg_match('~^https?://(\[[0-9a-f:.]+\]|[a-z0-9.-]+)(?::([1-9][0-9]{0,4}))?(?:[/?#]|$)~i', $url, $parts)
            || (int) ($parts[2] ?? 0) > 65535) {
            $this->block();
        }

        $host = strtolower(trim($parts[1], '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!$this->isPublic($host)) {
                $this->block();
            }
        } else {
            // Exclude short names and ambiguous numeric/octal/hex host spellings.
            if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                || !preg_match('/\.[a-z][a-z0-9-]*$/D', $host)
                || preg_match('/\.(localhost|local|internal|home\.arpa|onion)$/D', $host)) {
                $this->block();
            }
        }

        return $host;
    }

    public function address(#[\SensitiveParameter] string $url): string
    {
        $host = $this->validatedHost($url);
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $addresses = $this->dns->addresses($host);

        if (!$addresses) {
            throw new FeedFetchException('network', 'Feed hostname could not be resolved.');
        }
        foreach ($addresses as $address) {
            if (!$this->isPublic($address)) {
                $this->block();
            }
        }

        return $addresses[0];
    }

    private function isPublic(string $address): bool
    {
        if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
            return false;
        }
        if (str_contains($address, ':')) {
            return IpUtils::checkIp($address, '2000::/3')
                && !IpUtils::checkIp($address, ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20']);
        }

        return !IpUtils::checkIp($address, [
            '0.0.0.0/8', '100.64.0.0/10', '168.63.129.16', '192.0.0.0/24', '192.88.99.0/24',
            '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4',
        ]);
    }

    private function block(): never
    {
        throw new FeedFetchException('blocked', 'URL blocked by the public network policy.');
    }
}
