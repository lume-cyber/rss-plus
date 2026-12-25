<?php

namespace Tests\Feature;

use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Rss\FeedFetchException;
use App\Rss\FeedPostFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FeedFetchReliabilityTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('failedResponses')]
    public function test_failed_refresh_preserves_timestamp(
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

        try {
            (new RefreshFeedJob($feed))
                ->handle(app(FeedPostFetcher::class));

            $this->fail('Expected feed fetch failure.');
        } catch (FeedFetchException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertSame($status, $e->httpStatus);
        }

        $this->assertEquals(
            $previous,
            $feed->refresh()->last_fetched_at
        );
    }

    public static function failedResponses(): array
    {
        return [
            '404' => ['', 404, 'http'],
            '403' => ['', 403, 'http'],
            '429' => ['', 429, 'http'],
            '503' => ['', 503, 'http'],
            'HTML response' => [
                '<html><body>Website</body></html>',
                200,
                'invalid_feed',
            ],
            'broken XML' => [
                '<rss><channel>',
                200,
                'invalid_feed',
            ],
        ];
    }

    public function test_valid_empty_feed_updates_timestamp(): void
    {
        $previous = time() - 86400;

        $feed = Feed::factory()->create([
            'url' => 'https://example.com/rss',
            'last_fetched_at' => $previous,
        ]);

        Http::preventStrayRequests();

        Http::fake([
            'example.com/*' => Http::response(
                '<rss version="2.0"><channel/></rss>'
            ),
        ]);

        (new RefreshFeedJob($feed))
            ->handle(app(FeedPostFetcher::class));

        $this->assertGreaterThan(
            $previous,
            $feed->refresh()->last_fetched_at
        );

        $this->assertSame(0, $feed->posts()->count());
    }
}
