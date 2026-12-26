<?php

namespace Tests\Feature;

use App\Jobs\FetchPostThumbnailJob;
use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use App\Rss\FeedPostFetcher;
use App\Rss\RssParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ArticleDeduplicationTest extends TestCase
{
    use RefreshDatabase;

    private Feed $feed;
    private string $body;

    protected function setUp(): void
    {
        parent::setUp();
        $this->feed = Feed::forSubscription('https://example.com/rss');
        config(['app.load_post_thumbnails' => false]);
        Http::fake(fn () => Http::response($this->body));
    }

    private function refresh(array $entries, ?Feed $feed = null): void
    {
        $items = '';
        foreach ($entries as $entry) {
            [$guid, $url, $title, $time, $description] = $entry + [
                0 => '', 1 => 'https://example.com/news', 2 => 'News', 3 => 1700000000, 4 => 'Summary',
            ];
            $date = $time ? gmdate(DATE_RSS, $time) : '';
            $url = htmlspecialchars($url, ENT_XML1);
            $items .= "<item><guid>$guid</guid><link>$url</link><title>$title</title>"
                . "<pubDate>$date</pubDate><description>$description</description></item>";
        }
        $this->body = "<rss><channel>$items</channel></rss>";
        (new RefreshFeedJob($feed ?? $this->feed))->handle(app(FeedPostFetcher::class));
    }

    public function test_bbc_guid_variants_create_one_post_and_one_thumbnail_job(): void
    {
        Queue::fake();
        config(['app.load_post_thumbnails' => true]);
        $link = 'https://www.bbc.co.uk/sport/articles/example?at_medium=RSS&at_campaign=rss';
        $a = ['article#2', $link, 'The 26 best sports photos', 1798187733];
        $b = ['article#8', $link, 'The 26 best sports photos', 1798187733];
        $this->refresh([$a, $b]);
        $first = Post::sole();
        $this->assertSame($link, $first->url);
        $this->assertSame('article#2', $first->guid);

        $this->refresh([$b, $a]);
        $this->refresh([$b]);
        $this->assertSame($first->getAttributes(), Post::sole()->getAttributes());
        Queue::assertPushed(FetchPostThumbnailJob::class, 1);
    }

    public function test_daring_fireball_repeated_destination_and_other_feeds_remain_distinct(): void
    {
        $link = 'https://example.com/sponsor';
        $entries = [
            ['a', $link, 'Give agents an identity', 1797784206],
            ['b', $link, '[Sponsor] Give agents an identity', 1797297254],
            ['c', $link, 'Give agents an identity', 1797784207],
            ['d', $link, 'Another title', 1797784206],
        ];
        $this->refresh($entries);
        $this->refresh(array_reverse($entries));
        $this->refresh([$entries[0]], Feed::forSubscription('https://example.com/other'));
        $this->assertDatabaseCount('posts', 5);
        $this->assertSame(4, $this->feed->posts()->count());
    }

    public function test_existing_guid_edits_take_precedence_regardless_of_input_order(): void
    {
        $this->refresh([['stable']]);
        $post = Post::sole();
        $post->thumbnail = 'thumbs/original.jpg';
        $post->save();

        $url = 'https://example.com/revised?id=1&utm_source=reader';
        $this->refresh([
            ['new-guid', 'https://example.com/revised?id=1', ' Revised  title ', 1700000001],
            ['stable', $url, 'Revised title', 1700000001, ''],
        ]);
        $updated = Post::sole();
        $this->assertTrue($updated->is($post));
        $this->assertSame('stable', $updated->guid);
        $this->assertSame('Revised title', $updated->title);
        $this->assertSame('Summary', $updated->description);
        $this->assertSame('thumbs/original.jpg', $updated->thumbnail);
        $this->assertSame($url, $updated->url);
        $this->assertEquals(1700000001, $updated->published_at);
    }

    public function test_missing_metadata_does_not_produce_false_matches_or_invent_dates(): void
    {
        $url = 'https://example.com/news';
        $this->refresh([[''], ['a', $url, ''], ['b', ''], ['c', $url, 'News', 0]]);
        $this->assertSame($url, Post::sole()->guid);
        $xml = '<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>News</title>'
            . '<link href="https://example.com/news"/><id>example</id></entry></feed>';
        $this->assertSame([], (new RssParser())->parseRssDataToPosts($xml));
    }

    public function test_batch_boundary_does_not_allow_a_second_copy(): void
    {
        $entries = [];
        for ($i = 0; $i < 250; $i++) {
            $entries[] = ["guid-$i", "https://example.com/?article=$i"];
        }
        $entries[] = ['last', 'https://example.com/?article=0&fbclid=abc'];
        $this->refresh($entries);
        $this->refresh($entries);
        $this->assertDatabaseCount('posts', 250);
    }

    public function test_upgrade_and_audit_preserve_legacy_duplicates_and_metadata(): void
    {
        $migration = require database_path('migrations/2026_12_25_000002_index_posts_by_feed_and_publication.php');
        $migration->down();
        $a = Post::factory()->create([
            'feed_id' => $this->feed->id, 'guid' => 'first', 'title' => 'News',
            'url' => 'https://example.com/news', 'published_at' => 1700000000,
            'thumbnail' => 'thumbs/first.jpg',
        ]);
        $b = $a->replicate();
        $b->guid = 'second';
        $b->thumbnail = 'thumbs/second.jpg';
        $b->save();
        $snapshot = fn () => DB::table('posts')->orderBy('id')->get()->toJson();
        $before = $snapshot();
        $migration->up();
        $this->artisan('rss:audit-duplicates')
            ->expectsOutput("Feed {$this->feed->id} | posts {$a->id} and {$b->id}")
            ->expectsOutput('Potential duplicate posts: 1')->assertSuccessful();
        $this->artisan('rss:audit-duplicates', ['--feed' => 999])
            ->expectsOutput('Potential duplicate posts: 0')->assertSuccessful();
        $this->refresh([['another']]);
        $this->assertSame($before, $snapshot());
    }
}
