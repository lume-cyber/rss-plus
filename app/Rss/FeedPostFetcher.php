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
        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withUserAgent('rss-plus/0.2.0')
                ->get($feed->url);
        } catch (ConnectionException $e) {
            throw new FeedFetchException(
                'network',
                'Feed connection failed or timed out.'
            );
        }

        if (!$response->successful()) {
            throw new FeedFetchException(
                'http',
                'Feed returned HTTP ' . $response->status(),
                $response->status()
            );
        }

        try {
            return $this->rssParser->parseRssDataToPosts(
                $response->body()
            );
        } catch (UnexpectedValueException $e) {
            throw new FeedFetchException(
                'invalid_feed',
                $e->getMessage(),
                $response->status()
            );
        }
    }
}
