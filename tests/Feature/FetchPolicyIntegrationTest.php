<?php

namespace Tests\Feature;

use App\Jobs\FetchPostThumbnailJob;
use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use App\Rss\FeedPostFetcher;
use App\Rss\PostThumbnailFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FetchPolicyIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_blocked_feeds_preserve_cached_articles_and_apply_backoff(): void
    {
        Http::fake();
        $feed = Feed::factory()->create([
            'url' => 'http://127.0.0.1/feed?token=secret',
            'last_fetched_at' => 1700000000,
        ]);
        $post = Post::factory()->create(['feed_id' => $feed->id]);
        (new RefreshFeedJob($feed))->handle(app(FeedPostFetcher::class));
        $this->assertSame('blocked', $feed->refresh()->last_fetch_error_type);
        $this->assertStringNotContainsString('secret', $feed->last_fetch_error);
        $this->assertEquals(1700000000, $feed->last_fetched_at);
        $this->assertGreaterThanOrEqual($feed->last_attempted_at + 900, $feed->next_retry_at);
        $this->assertModelExists($post);
        $this->artisan('rss:test-feed', ['url' => $feed->url])
            ->expectsOutput('[blocked] URL blocked by the public network policy.')
            ->assertFailed();
        Http::assertNothingSent();
    }

    public static function unsafeThumbnails(): iterable
    {
        yield 'private article' => ['http://10.0.0.1/article', '', '', 0];
        yield 'private thumbnail' => ['https://example.com/a', 'http://[::1]/image', '', 1];
        yield 'SVG' => ['https://example.com/a', 'https://example.com/img', '<svg xmlns="http://www.w3.org/2000/svg"/>', 2];
        yield 'HTML' => ['https://example.com/a', 'https://example.com/img', '<html>Not an image</html>', 2];
        yield 'truncated' => ['https://example.com/a', 'https://example.com/img', "GIF89a\1\0\1\0", 2];
        yield 'oversized' => ['https://example.com/a', 'https://example.com/img', str_repeat('x', 1_000_001), 2];
    }

    #[DataProvider('unsafeThumbnails')]
    public function test_unsafe_thumbnails_are_isolated(string $article, string $image, string $data, int $requests): void
    {
        Storage::fake('public');
        Http::fakeSequence()
            ->push('<meta property="og:image" content="' . $image . '">')
            ->push($data, 200, ['Content-Type' => 'image/png']);
        $feed = Feed::factory()->create(['last_fetch_status' => 'success']);
        $post = Post::factory()->create(['feed_id' => $feed->id, 'url' => $article, 'thumbnail' => 'existing.png']);
        (new FetchPostThumbnailJob($post))->handle(app(PostThumbnailFetcher::class));
        $this->assertSame('existing.png', $post->refresh()->thumbnail);
        $this->assertSame('success', $feed->refresh()->last_fetch_status);
        $this->assertSame([], Storage::disk('public')->allFiles());
        Http::assertSentCount($requests);
    }
}
