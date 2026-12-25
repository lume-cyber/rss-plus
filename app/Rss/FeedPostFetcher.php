<?php

namespace App\Rss;

use App\Models\Feed;
use App\Models\Post;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class FeedPostFetcher
{
    public function __construct(
        protected RssParser $rssParser
    ) {
    }

    /**
     * @return Post[]
     * @throws FeedFetchException
     */
    public function fetchForFeed(Feed $feed): array
    {
        $limit = max(1, (int) config('app.feed_max_bytes'));
        $deadline = microtime(true) + 10;

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withOptions(['stream' => true, 'read_timeout' => 5])
                ->withUserAgent('rss-plus/0.2.0')
                ->get($feed->url);
        } catch (ConnectionException $e) {
            throw new FeedFetchException(
                'network',
                'Feed connection failed or timed out.'
            );
        }

        $body = $response->toPsrResponse()->getBody();
        try {
            if (!$response->successful()) {
                throw new FeedFetchException(
                    'http',
                    'Feed returned HTTP ' . $response->status(),
                    $response->status()
                );
            }

            $xml = '';
            while (!$body->eof()) {
                $chunk = $body->read(min(65536, $limit - strlen($xml) + 1));
                if (microtime(true) > $deadline || ($chunk === '' && !$body->eof())) {
                    throw new FeedFetchException('network', 'Feed download stalled or timed out.');
                }

                $xml .= $chunk;
                if (strlen($xml) > $limit) {
                    throw new FeedFetchException('too_large', 'Feed exceeds the configured byte limit.', $response->status());
                }
            }
        } catch (FeedFetchException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            throw new FeedFetchException('network', 'Feed download failed or timed out.');
        } finally {
            $body->close();
        }

        try {
            return $this->rssParser->parseRssDataToPosts($xml);
        } catch (UnexpectedValueException $e) {
            throw new FeedFetchException(
                'invalid_feed',
                $e->getMessage(),
                $response->status()
            );
        }
    }
}
