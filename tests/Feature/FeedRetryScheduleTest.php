<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeed;
use App\Config\ConfiguredFeedList;
use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class FeedRetryScheduleTest extends TestCase
{
    public function test_feed_waiting_for_retry_is_not_dispatched(): void
    {
        Queue::fake();

        $feed = new Feed();
        $feed->last_fetched_at = 0;
        $feed->next_retry_at = time() + 900;

        $configured = new ConfiguredFeed(
            $feed,
            'Test feed',
            'https://example.com/rss',
            '',
            [],
            false,
        );

        $list = new ConfiguredFeedList([$configured]);

        $this->assertFalse($configured->isOutdated());
        $this->assertSame(0, $list->reloadOutdatedFeeds());

        Queue::assertNotPushed(RefreshFeedJob::class);
    }

    public function test_feed_is_dispatched_when_retry_becomes_due(): void
    {
        Queue::fake();

        $feed = new Feed();
        $feed->last_fetched_at = time() - 60;
        $feed->next_retry_at = time() - 1;

        $configured = new ConfiguredFeed(
            $feed,
            'Test feed',
            'https://example.com/rss',
            '',
            [],
            false,
        );

        $list = new ConfiguredFeedList([$configured]);

        $this->assertTrue($configured->isOutdated());
        $this->assertSame(1, $list->reloadOutdatedFeeds());

        Queue::assertPushed(RefreshFeedJob::class, 1);
    }
}
