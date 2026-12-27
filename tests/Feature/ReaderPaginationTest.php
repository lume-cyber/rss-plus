<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeedProvider;
use App\Models\Feed;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ReaderPaginationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://example.com/a.xml?x=a+b&y=2';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $provider = new ConfiguredFeedProvider();
        $provider->loadFromString(self::URL." A #News\n-https://example.com/b.xml B #Hidden");
        $this->app->instance(ConfiguredFeedProvider::class, $provider);
        foreach ($provider->getAll() as $configured) {
            $configured->feed->last_fetched_at = time();
            $configured->feed->save();
        }
    }

    private function page(string $path = '/', array $params = []): array
    {
        return $this->get($path.'?'.http_build_query($params), ['X-Inertia' => 'true'])
            ->assertOk()->assertJsonPath('component', 'Posts')->json('props');
    }

    private function seedArticles(int $count): array
    {
        $feed = Feed::whereUrl(self::URL)->firstOrFail();
        $start = Post::count();
        return Post::factory($count)->sequence(fn ($sequence) => [
            'guid' => 'article-'.($start + $sequence->index),
        ])->create([
            'feed_id' => $feed->id, 'published_at' => 1700000000,
            'title' => 'News', 'description' => 'Plain text',
        ])->pluck('id')->reverse()->values()->all();
    }

    public function test_tied_pages_survive_newer_equal_and_backdated_inserts_in_both_directions(): void
    {
        $expected = $this->seedArticles(235);
        $first = $this->page();
        $this->assertNull($first['previous']);
        $this->assertArrayNotHasKey('snapshot_id', $first['posts'][0]);
        $this->assertSame(array_slice($expected, 100, 100), array_column($this->page('/', ['page' => 2])['posts'], 'id'));

        foreach ([1700000001, 1700000000, 1699999999] as $time) {
            Post::factory()->create(['feed_id' => Feed::whereUrl(self::URL)->firstOrFail()->id, 'guid' => 'new-'.$time, 'published_at' => $time]);
        }
        $second = $this->page('/', ['page' => 2, 'cursor' => $first['next']]);
        $third = $this->page('/', ['page' => 3, 'cursor' => $second['next']]);
        $this->assertNull($third['next']);
        $this->assertSame($expected, array_column([...$first['posts'], ...$second['posts'], ...$third['posts']], 'id'));
        $back = $this->page('/', ['page' => 2, 'cursor' => $third['previous']]);
        $this->assertSame($second['posts'], $back['posts']);
        $this->assertSame($first['posts'], $this->page('/', ['page' => 1, 'cursor' => $back['previous']])['posts']);
        $this->assertNotSame($first['posts'][0]['id'], $this->page()['posts'][0]['id']);
    }

    public function test_lookahead_is_exact_and_numbered_pages_remain_valid(): void
    {
        foreach ([0, 99, 100, 101] as $count) {
            $this->seedArticles($count - Post::count());
            $page = $this->page();
            $this->assertCount(min(100, $count), $page['posts']);
            $this->assertSame($count > 100, $page['next'] !== null);
        }
        $this->assertCount(1, $this->page('/', ['page' => 2, 'cursor' => 'invalid'])['posts']);
        $this->assertSame([], $this->page('/', ['page' => 3])['posts']);
    }

    public function test_literal_search_and_scoped_cursors_on_tag_and_legacy_feed_urls(): void
    {
        $ids = $this->seedArticles(102);
        $path = '/f/'.urlencode(urlencode(self::URL));
        Post::whereKey($ids[0])->update(['description' => '0 100% under_score ! \\ café']);
        Post::factory()->create(['feed_id' => Feed::where('url', '!=', self::URL)->firstOrFail()->id,
            'title' => '0 100% under_score ! \\ café', 'description' => 'News']);
        $first = $this->page('/t/News', ['query' => 'News']);
        $next = $this->page('/t/News', ['query' => 'News', 'page' => 2, 'cursor' => $first['next']]);
        $this->assertSame(array_slice($ids, 100), array_column($next['posts'], 'id'));
        foreach (['0', '%', '_', '!', '\\', 'café'] as $term) {
            $this->assertSame([$ids[0]], array_column($this->page('/', ['query' => $term])['posts'], 'id'));
        }
        $this->assertCount(1, $this->page('/t/Hidden', ['query' => 'News'])['posts']);
        $this->assertCount(100, $this->page($path, ['query' => 'News', 'cursor' => $first['next']])['posts']);
        $this->assertCount(1, $this->page('/t/News', ['query' => '%', 'cursor' => $first['next']])['posts']);
        $this->assertSame(self::URL, $this->page($path)['feed']);
    }

    public function test_home_excludes_hidden_rows_and_paginates_across_multiple_feeds(): void
    {
        $provider = app(ConfiguredFeedProvider::class);
        $provider->loadFromString(self::URL." A #News\n-https://example.com/b.xml B #Hidden\nhttps://example.com/c.xml C #News");
        $this->seedArticles(100);
        foreach (['b', 'c'] as $name) {
            Post::factory()->create([
                'feed_id' => Feed::whereUrl("https://example.com/$name.xml")->firstOrFail()->id,
                'published_at' => 1700000001, 'title' => "News $name",
            ]);
        }
        $first = $this->page();
        $this->assertSame('News c', $first['posts'][0]['title']);
        $next = $this->page('/', ['page' => 2, 'cursor' => $first['next']]);
        $this->assertCount(1, $next['posts']);
        $this->assertNull($next['next']);
        $this->assertSame([], $this->page('/', ['query' => 'News b'])['posts']);
    }

    public function test_catalogue_creation_is_batched_and_warm_home_has_no_per_post_queries(): void
    {
        $config = implode("\n", array_map(fn ($i) => "https://example.com/$i Feed_$i", range(1, 100)));
        $provider = new ConfiguredFeedProvider();
        DB::enableQueryLog();
        $provider->loadFromString($config);
        $this->assertCount(3, DB::getQueryLog());
        $this->seedArticles(101);
        DB::flushQueryLog();
        $this->page();
        $queries = collect(DB::getQueryLog())->pluck('query');
        $this->assertCount(1, $queries->filter(fn ($sql) => str_contains($sql, 'from "posts"')));
        $this->assertLessThanOrEqual(2, $queries->count());
    }
}
