<?php

namespace Tests\Feature;

use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Rss\FeedPostFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FeedFetchReliabilityTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('failedResponses')]
    public function test_failed_refresh_records_health(
        string $body,
        int $status,
        string $reason
    ): void {
        $previous = time() - 86400;

        $feed = Feed::factory()->create([
            'url' => 'https://example.com/rss',
            'last_fetched_at' => $previous,
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'example.com/*' => Http::response($body, $status),
        ]);

        $before = time();

        (new RefreshFeedJob($feed))
            ->handle(app(FeedPostFetcher::class));

        $feed->refresh();

        $this->assertEquals($previous, $feed->last_fetched_at);
        $this->assertSame('failed', $feed->last_fetch_status);
        $this->assertSame($reason, $feed->last_fetch_error_type);
        $this->assertEquals($status, $feed->last_fetch_error_http_status);
        $this->assertEquals(1, $feed->consecutive_failures);
        $this->assertGreaterThanOrEqual($before, $feed->last_attempted_at);
        $this->assertGreaterThanOrEqual($before + 900, $feed->next_retry_at);
        $this->assertLessThanOrEqual(time() + 900, $feed->next_retry_at);
    }

    public static function failedResponses(): array
    {
        return [
            '404' => ['', 404, 'http'],
            '403' => ['', 403, 'http'],
            '429' => ['', 429, 'http'],
            '503' => ['', 503, 'http'],
            'HTML' => ['<html><body>Website</body></html>', 200, 'invalid_feed'],
            'broken XML' => ['<rss><channel>', 200, 'invalid_feed'],
        ];
    }

    public function test_success_clears_previous_failure(): void
    {
        $feed = Feed::factory()->create([
            'url' => 'https://example.com/rss',
            'last_fetched_at' => time() - 86400,
            'last_fetch_status' => 'failed',
            'last_fetch_error_type' => 'http',
            'last_fetch_error' => 'Previous failure',
            'last_fetch_error_http_status' => 503,
            'consecutive_failures' => 3,
            'next_retry_at' => time() + 3600,
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'example.com/*' => Http::response(
                '<rss version="2.0"><channel/></rss>'
            ),
        ]);

        (new RefreshFeedJob($feed))
            ->handle(app(FeedPostFetcher::class));

        $feed->refresh();

        $this->assertSame('success', $feed->last_fetch_status);
        $this->assertEquals(0, $feed->consecutive_failures);
        $this->assertEquals(0, $feed->last_fetch_article_count);
        $this->assertNull($feed->last_fetch_error);
        $this->assertNull($feed->last_fetch_error_type);
        $this->assertNull($feed->last_fetch_error_http_status);
        $this->assertNull($feed->next_retry_at);
        $this->assertGreaterThan(time() - 10, $feed->last_fetched_at);
    }

    public function test_download_limit_accepts_exact_size_and_rejects_one_extra_byte(): void
    {
        $xml = '<rss><channel/></rss>';
        config(['app.feed_max_bytes' => strlen($xml)]);
        $feed = Feed::factory()->create(['url' => 'https://example.com/rss']);
        Http::fakeSequence()->push($xml)->push($xml . ' ');
        $job = new RefreshFeedJob($feed);

        $job->handle(app(FeedPostFetcher::class));
        $this->assertSame('success', $feed->refresh()->last_fetch_status);
        $lastSuccess = $feed->last_fetched_at;

        $job->handle(app(FeedPostFetcher::class));
        $this->assertSame('too_large', $feed->refresh()->last_fetch_error_type);
        $this->assertSame($lastSuccess, $feed->last_fetched_at);
        $this->assertNotNull($feed->next_retry_at);
    }

    public function test_network_failure_is_recorded(): void
    {
        $feed = Feed::factory()->create([
            'url' => 'https://example.com/rss',
            'last_fetched_at' => 0,
        ]);

        Http::preventStrayRequests();

        Http::fake(fn () => throw new ConnectionException(
            'Simulated timeout'
        ));

        (new RefreshFeedJob($feed))
            ->handle(app(FeedPostFetcher::class));

        $feed->refresh();

        $this->assertSame('network', $feed->last_fetch_error_type);
        $this->assertNull($feed->last_fetch_error_http_status);
        $this->assertEquals(0, $feed->last_fetched_at);
    }

    public function test_retry_delay_increases_and_is_capped(): void
    {
        $feed = Feed::factory()->create([
            'url' => 'https://example.com/rss',
            'consecutive_failures' => 0,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'example.com/*' => Http::response('', 503),
        ]);

        foreach ([900, 1800, 3600, 7200, 14400, 28800, 57600, 86400, 86400] as $delay) {
            $before = time();

            (new RefreshFeedJob($feed))
                ->handle(app(FeedPostFetcher::class));

            $feed->refresh();

            $this->assertGreaterThanOrEqual($before + $delay, $feed->next_retry_at);
            $this->assertLessThanOrEqual(time() + $delay, $feed->next_retry_at);
        }

        $this->assertEquals(9, $feed->consecutive_failures);
    }
}
