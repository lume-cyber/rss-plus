<?php

namespace App\Rss;

use App\Models\Feed;
use App\Models\Post;
use App\Rss\Http\PublicHttpClient;
use UnexpectedValueException;

class FeedPostFetcher
{
    public function __construct(
        private RssParser $rssParser,
        private PublicHttpClient $client,
    ) {
    }

    /**
     * @return Post[]
     * @throws FeedFetchException
     */
    public function fetchForFeed(Feed $feed): array
    {
        $limit = max(1, (int) config('app.feed_max_bytes'));
        $response = $this->client->get($feed->url, $limit);
        if (!$response->successful()) {
            throw new FeedFetchException(
                'http',
                'Feed returned HTTP ' . $response->status(),
                $response->status()
            );
        }

        try {
            return $this->rssParser->parseRssDataToPosts($response->body());
        } catch (UnexpectedValueException $e) {
            throw new FeedFetchException(
                'invalid_feed',
                $e->getMessage(),
                $response->status()
            );
        }
    }
}
