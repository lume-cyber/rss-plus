<?php

namespace App\Jobs;

use App\Models\Feed;
use App\Rss\FeedFetchException;
use App\Rss\FeedPostFetcher;
use App\Rss\FeedPostStore;
use Illuminate\Bus\Queueable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Cache\Lock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RefreshFeedJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    // Recover if a process exits after locking but before the queue insert.
    public int $uniqueFor = 7200;

    public function __construct(
        protected Feed $feed
    ) {
    }

    private function executionLock(): WithoutOverlapping
    {
        return (new WithoutOverlapping($this->uniqueId()))->expireAfter(90)->releaseAfter(10);
    }

    public function middleware(): array
    {
        return [$this->executionLock()];
    }

    private function isLocked(string $key): bool
    {
        // Both configured drivers (file and array) expose read-only lock inspection.
        /** @var Lock $lock */
        $lock = Cache::lock($key);
        return $lock->isLocked();
    }

    public function state(): ?string
    {
        if (!$this->isLocked(UniqueLock::getKey($this))) {
            return null;
        }

        return $this->isLocked($this->executionLock()->getLockKey($this))
            ? 'processing'
            : 'queued';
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

        DB::transaction(function () use ($freshPosts, $loadThumbs, $attemptedAt, $duration) {
            // Write first so SQLite serializes concurrent imports before their lookup.
            // Health and posts become visible together at commit.
            $health = [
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
            ];
            Feed::query()->whereKey($this->feed->id)->update($health);

            foreach (app(FeedPostStore::class)->store($this->feed, $freshPosts) as $post) {
                if ($loadThumbs) {
                    dispatch(new FetchPostThumbnailJob($post))->afterCommit();
                }
            }

            $this->feed->forceFill($health)->syncOriginalAttributes(array_keys($health));
        });
    }

    public function uniqueId(): string
    {
        return strval($this->feed->id);
    }
}
