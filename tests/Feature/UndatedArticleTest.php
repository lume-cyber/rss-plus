<?php

namespace Tests\Feature;

use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use App\Rss\FeedPostFetcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class UndatedArticleTest extends TestCase
{
    use RefreshDatabase;

    private Feed $feed;
    private string $body;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->feed = Feed::forSubscription('https://example.com/rss');
        config(['app.load_post_thumbnails' => false]);
        Http::fake(fn () => Http::response($this->body));
    }

    private function refresh(string $xml): void
    {
        $this->body = $xml;
        (new RefreshFeedJob($this->feed))->handle(app(FeedPostFetcher::class));
        $this->assertSame('success', $this->feed->refresh()->last_fetch_status);
    }

    public static function formats(): array
    {
        return [
            'Atom' => ['<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>News</title>'
                . '<link href="https://example.com/news"/>%s%s</entry></feed>',
                '<id>stable</id>', '<published>%s</published>', '<updated>2023-11-14T22:13:20Z</updated>'],
            'RSS' => ['<rss xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><item><title>News</title>'
                . '<link>https://example.com/news</link>%s%s</item></channel></rss>',
                '<guid>stable</guid>', '<pubDate>%s</pubDate>', '<dc:date>2023-11-14T22:13:20Z</dc:date>'],
        ];
    }

    #[DataProvider('formats')]
    public function test_first_seen_survives_edits_and_late_dates(string $xml, string $id, string $date, string $backup): void
    {
        $seen = now()->timestamp;
        $this->refresh(sprintf($xml, $id, ''));
        $original = Post::sole();
        $this->assertSame('stable', $original->guid);
        $this->assertSame(1, $this->feed->last_fetch_article_count);
        $original->thumbnail = 'thumbs/original.jpg';
        $original->save();

        $edited = str_replace(['News', '/news'], ['Correction', '/new-link'], $xml);
        foreach (['', 'now', 'Friday', '2026-02-30', 'invalid'] as $bad) {
            $this->travel(1)->hour();
            $this->refresh(sprintf($edited, $id, sprintf($date, $bad)));
            $post = Post::sole();
            $this->assertTrue($post->is($original));
            $this->assertTrue($post->published_at_is_estimated);
            $this->assertSame($seen, $post->first_seen_at);
            $this->assertSame($seen, $post->published_at);
            $this->assertSame('Correction', $post->title);
            $this->assertSame('https://example.com/new-link', $post->url);
        }

        $this->refresh(sprintf($edited, $id, sprintf($date, 'invalid') . $backup));
        $this->assertSame(1700000000, Post::sole()->published_at);
        $this->refresh(sprintf($edited, $id, sprintf($date, '2023-11-14T22:13:21Z') . $backup));
        $this->refresh(sprintf($edited, $id, ''));
        $post = Post::sole();
        $this->assertTrue($post->is($original));
        $this->assertSame('thumbs/original.jpg', $post->thumbnail);
        $this->assertFalse($post->published_at_is_estimated);
        $this->assertSame($seen, $post->first_seen_at);
        $this->assertSame(1700000001, $post->published_at);
    }

    #[DataProvider('formats')]
    public function test_missing_identifier_uses_full_link_across_title_and_date_changes(
        string $xml, string $id, string $date, string $backup
    ): void {
        $this->refresh(sprintf($xml, '', sprintf($date, 'bad')));
        $original = Post::sole();
        $this->assertTrue($original->published_at_is_estimated);
        $this->assertSame($original->url, $original->guid);
        $this->travel(1)->day();
        $edited = str_replace('News', 'Edited', $xml);
        $this->refresh(sprintf($edited, str_replace('stable', ' ', $id), ''));
        $this->assertSame('Edited', Post::sole()->title);
        $this->assertSame($original->published_at, Post::sole()->published_at);
        $this->refresh(sprintf($edited, '', $backup));
        $this->assertTrue(Post::sole()->is($original));
        $this->assertSame(1700000000, Post::sole()->published_at);
    }

    public function test_estimates_never_match_other_ids_even_at_the_same_second(): void
    {
        $item = '<entry><title>News</title><link href="https://example.com/news"/><id>%s</id>%s</entry>';
        $feed = '<feed xmlns="http://www.w3.org/2005/Atom">%s</feed>';
        $undated = sprintf($item, 'a', '') . sprintf($item, 'b', '');
        $date = '<published>' . now()->toAtomString() . '</published>';
        $dated = sprintf($item, 'c', $date) . sprintf($item, 'd', $date);
        $this->refresh(sprintf($feed, $undated));
        $this->refresh(sprintf($feed, $undated . $dated));
        $this->assertSame(['a', 'b', 'c'], Post::orderBy('id')->pluck('guid')->all());
        $this->artisan('rss:audit-duplicates')->expectsOutput('Potential duplicate posts: 0')->assertSuccessful();

        $this->travel(1)->day();
        $this->refresh(sprintf($feed, $dated . $undated . sprintf($item, 'e', '')));
        $this->assertSame(['a', 'b', 'c', 'e'], Post::orderBy('id')->pluck('guid')->all());
    }
}
