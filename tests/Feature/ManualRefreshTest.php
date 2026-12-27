<?php

namespace Tests\Feature;

use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ManualRefreshTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://example.com/feed';
    private const ENDPOINT = '/manage/feeds/refresh';
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'rssplus-');
        file_put_contents($this->path, self::URL . " Example\n");
        config([
            'app.config_file' => $this->path,
            'rssplus.admin.enabled' => true,
            'rssplus.admin.allow_http' => true,
            'rssplus.admin.username' => 'admin',
            'rssplus.admin.password_hash' => password_hash('test', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        unlink($this->path);
        parent::tearDown();
    }

    private function authenticate(): void
    {
        $this->withServerVariables(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'test']);
    }

    public function test_admin_authentication_and_transport_rules_apply(): void
    {
        $data = ['url' => self::URL];
        $this->postJson(self::ENDPOINT, $data)->assertUnauthorized();
        $this->getJson('/manage/feeds')->assertUnauthorized();
        $this->withServerVariables(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'wrong']);
        $this->postJson(self::ENDPOINT, $data)->assertUnauthorized();
        $this->authenticate();
        config(['rssplus.admin.allow_http' => false]);
        $this->postJson(self::ENDPOINT, $data)->assertForbidden();
        config(['rssplus.admin.enabled' => false]);
        $this->postJson(self::ENDPOINT, $data)->assertNotFound();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_only_current_configured_urls_are_allowed(): void
    {
        $this->authenticate();
        Feed::forSubscription('https://example.com/removed');
        $this->postJson(self::ENDPOINT, [])->assertUnprocessable();
        foreach (['https://example.com/removed', self::URL . '?extra=1'] as $url) {
            $this->postJson(self::ENDPOINT, ['url' => $url])->assertNotFound();
        }
        $this->assertDatabaseCount('feeds', 1);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_manual_and_scheduled_requests_share_one_job_even_with_sync_default(): void
    {
        $this->authenticate();
        config(['queue.default' => 'sync']);
        $this->postJson(self::ENDPOINT, ['url' => self::URL])
            ->assertAccepted()->assertJsonPath('state', 'queued');
        $feed = Feed::sole();
        $this->postJson(self::ENDPOINT, ['url' => self::URL])->assertConflict();
        dispatch(new RefreshFeedJob($feed));
        $this->assertDatabaseCount('jobs', 1);
        $this->getJson('/manage/feeds')->assertJsonPath('feeds.0.refresh_state', 'queued');

        Http::fake(function () use ($feed) {
            $this->assertSame('processing', (new RefreshFeedJob($feed))->state());
            return Http::response('<rss><channel/></rss>');
        });
        Queue::connection('database')->pop()->fire();
        $this->assertSame('success', $feed->refresh()->last_fetch_status);
        $this->assertNull((new RefreshFeedJob($feed))->state());
        $this->postJson(self::ENDPOINT, ['url' => self::URL])->assertTooManyRequests();
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_manual_retry_preserves_health_and_articles_then_recovers(): void
    {
        $this->authenticate();
        $feed = Feed::forSubscription(self::URL);
        $previous = time() - 7200;
        $feed->forceFill([
            'last_fetched_at' => $previous,
            'last_fetch_status' => 'failed',
            'last_fetch_error' => 'Invalid feed XML.',
            'consecutive_failures' => 1,
            'next_retry_at' => time() + 900,
        ])->save();
        $post = Post::factory()->create(['feed_id' => $feed->id]);
        $before = $feed->refresh()->getAttributes();
        Http::fakeSequence()->push('', 503)->push('<rss><channel/></rss>');

        $this->postJson(self::ENDPOINT, ['url' => self::URL])->assertAccepted();
        $this->assertSame($before, $feed->refresh()->getAttributes());
        $this->assertModelExists($post);
        Queue::connection('database')->pop()->fire();
        $this->assertSame(2, $feed->refresh()->consecutive_failures);
        $this->assertSame(503, $feed->last_fetch_error_http_status);
        $this->assertEquals($previous, $feed->last_fetched_at);
        $this->assertGreaterThan(time() + 1700, $feed->next_retry_at);

        $this->travel(31)->seconds();
        $this->postJson(self::ENDPOINT, ['url' => self::URL])->assertAccepted();
        Queue::connection('database')->pop()->fire();
        $this->getJson('/manage/feeds')->assertJsonPath('feeds.0.last_fetch_status', 'success')
            ->assertJsonPath('feeds.0.refresh_state', null)
            ->assertJsonPath('feeds.0.next_retry_at', null)
            ->assertJsonPath('feeds.0.consecutive_failures', 0)
            ->assertJsonPath('feeds.0.last_fetch_error', null);
        $this->assertGreaterThan($previous, $feed->refresh()->last_fetched_at);
        $this->assertModelExists($post);
    }
}
