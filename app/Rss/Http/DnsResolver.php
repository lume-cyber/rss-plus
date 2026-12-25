<?php

namespace App\Rss\Http;

class DnsResolver
{
    /** @return list<string> */
    public function addresses(string $host): array
    {
        // Absolute names avoid the system's local DNS search suffixes.
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
        if (!$records) {
            return [];
        }

        return [...array_column($records, 'ip'), ...array_column($records, 'ipv6')];
    }
}
