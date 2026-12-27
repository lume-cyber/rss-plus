<?php

namespace App\Rss\Http;

use App\Rss\FeedFetchException;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class PublicHttpClient
{
    public function __construct(private PublicDestination $destination)
    {
    }

    public function get(#[\SensitiveParameter] string $url, int $limit): Response
    {
        $deadline = hrtime(true) + 10_000_000_000;
        $remainingBytes = $limit;
        for ($hop = 0; ; $hop++) {
            $ip = $this->destination->address($url);
            $remaining = ($deadline - hrtime(true)) / 1e9;
            if ($remaining < 0.01 || !defined('CURLOPT_CONNECT_TO')) {
                throw new FeedFetchException('network', 'Secure connection unavailable or timed out.');
            }

            $response = $this->request($url, $ip, $remaining, $remainingBytes);
            if (!in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            $locations = $response->toPsrResponse()->getHeader('Location');
            $remainingBytes -= strlen($response->body());
            $response->close();
            if ($hop >= 3 || count($locations) !== 1 || $locations[0] === ''
                || str_contains($locations[0], '\\') || preg_match('/[\x00-\x20\x7f]/', $locations[0])) {
                throw new FeedFetchException('blocked', 'Invalid redirect or redirect limit reached.');
            }

            try {
                $base = new Uri($url);
                // Parse network-path references with an explicit scheme for bracketed IPv6 hosts.
                $location = str_starts_with($locations[0], '//')
                    ? $base->getScheme() . ':' . $locations[0]
                    : $locations[0];
                $next = UriResolver::resolve($base, new Uri($location));
            } catch (\InvalidArgumentException) {
                throw new FeedFetchException('blocked', 'Invalid redirect destination.');
            }
            if ($base->getScheme() === 'https' && $next->getScheme() !== 'https') {
                throw new FeedFetchException('blocked', 'Insecure redirect blocked.');
            }
            $url = (string) $next;
        }
    }

    private function request(#[\SensitiveParameter] string $url, string $ip, float $timeout, int $limit): Response
    {
        $target = str_contains($ip, ':') ? "[$ip]" : $ip;
        $sink = new DownloadBuffer(Utils::streamFor(), $limit);

        try {
            $response = Http::withUserAgent('rss-plus/0.3.0')
                ->withoutRedirecting()
                ->withOptions([
                    'verify' => true,
                    'proxy' => '',
                    'connect_timeout' => min(5, $timeout),
                    'timeout' => $timeout,
                    // Match every authority on this one request. Keep the original hostname for TLS.
                    'curl' => [CURLOPT_CONNECT_TO => ["::$target:"], CURLOPT_FRESH_CONNECT => true],
                ])
                ->setHandler(static function ($request, $options) use ($sink) {
                    // Force cURL. The PHP stream handler cannot enforce address pinning.
                    $options['sink'] = $sink;
                    return (new CurlHandler())($request, $options);
                })
                ->get($url);
        } catch (\Exception $error) {
            if ($sink->overflow) {
                throw new FeedFetchException('too_large', 'Feed exceeds the configured byte limit.');
            }
            // Transport exceptions can include full URLs. Do not chain or log them.
            throw new FeedFetchException('network', 'Feed connection failed or timed out.');
        }

        if ($response->toPsrResponse()->getBody()->getSize() > $limit) {
            throw new FeedFetchException('too_large', 'Feed exceeds the configured byte limit.', $response->status());
        }

        return $response;
    }
}
