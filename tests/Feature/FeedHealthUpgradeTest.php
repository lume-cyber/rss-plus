<?php

namespace Tests\Feature;

use App\Models\Feed;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FeedHealthUpgradeTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_subscriptions_and_articles_survive_upgrade(): void
    {
        $migration = require database_path('migrations/2026_12_25_000001_add_feed_health_to_feeds_table.php');
        $migration->down();
        $feed = Feed::factory()->create(['last_fetched_at' => 1700000000]);
        $post = Post::factory()->create(['feed_id' => $feed->id]);

        $migration->up();

        $this->assertDatabaseHas('feeds', [
            'id' => $feed->id,
            'url' => $feed->url,
            'last_fetched_at' => 1700000000,
            'consecutive_failures' => 0,
            'last_fetch_status' => null,
            'next_retry_at' => null,
        ]);
        $this->assertDatabaseHas('posts', [
            'id' => $post->id,
            'feed_id' => $feed->id,
            'guid' => $post->guid,
            'title' => $post->title,
        ]);
    }
}
