<?php

namespace App\Jobs;

use App\Models\Feed;
use App\Rss\FeedFetchException;
use App\Rss\FeedPostFetcher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RefreshFeedJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        protected Feed $feed
    ) {
    }

    public function handle(FeedPostFetcher $postFetcher): void
    {
        $attemptedAt = time();
        $started = hrtime(true);

        try {
            $freshPosts = $postFetcher->fetchForFeed($this->feed);
        } catch (FeedFetchException $e) {
            $failures = (int) $this->feed->consecutive_failures + 1;

            $delay = min(
                86400,
                900 * (2 ** min($failures - 1, 7))
            );

            $this->feed->forceFill([
                'last_attempted_at' => $attemptedAt,
                'last_fetch_status' => 'failed',
                'last_fetch_error_type' => $e->reason,
                'last_fetch_error' => $e->getMessage(),
                'last_fetch_error_http_status' => $e->httpStatus,
                'last_fetch_duration_ms' => (int) ((hrtime(true) - $started) / 1000000),
                'last_fetch_article_count' => null,
                'consecutive_failures' => $failures,
                'next_retry_at' => time() + $delay,
            ])->save();

            return;
        }

        $duration = (int) ((hrtime(true) - $started) / 1000000);
        $loadThumbs = config('app.load_post_thumbnails', false);

        foreach ($freshPosts as $post) {
            $post = $this->feed->posts()->updateOrCreate(
                ['guid' => $post->guid],
                $post->getAttributes(),
            );

            if ($loadThumbs && $post->wasRecentlyCreated) {
                dispatch(new FetchPostThumbnailJob($post));
            }
        }

        $this->feed->forceFill([
            'last_fetched_at' => time(),
            'last_attempted_at' => $attemptedAt,
            'last_fetch_status' => 'success',
            'last_fetch_error_type' => null,
            'last_fetch_error' => null,
            'last_fetch_error_http_status' => null,
            'last_fetch_duration_ms' => $duration,
            'last_fetch_article_count' => count($freshPosts),
            'consecutive_failures' => 0,
            'next_retry_at' => null,
        ])->save();
    }

    public function uniqueId(): string
    {
        return strval($this->feed->id);
    }
}
