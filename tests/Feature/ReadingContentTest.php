<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeedProvider;
use App\Models\Feed;
use App\Models\Reader;
use App\Rss\FeedPostStore;
use App\Rss\RssParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ReadingContentTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = 'https://localhost/reader';
    private Feed $feed;
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Queue::fake();
        $this->file = tempnam(sys_get_temp_dir(), 'rss-reading-');
        file_put_contents($this->file, 'https://example.com/rss News');
        config(['app.config_file' => $this->file, 'rssplus.reader.enabled' => true]);
        $this->feed = Feed::forSubscription('https://example.com/rss');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    private function login(): void
    {
        $password = bin2hex(random_bytes(18));
        Reader::query()->forceCreate(['id' => 1, 'username' => 'reader', 'password_hash' => Hash::make($password)]);
        $this->post(self::ROOT.'/login', ['username' => 'reader', 'password' => $password])->assertStatus(303);
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function import(string $body, int $count = 1): void
    {
        $xml = '<rss xmlns:c="http://purl.org/rss/1.0/modules/content/"><channel>';
        for ($i = 1; $i <= $count; $i++) {
            $xml .= "<item><guid>entry-$i</guid><title>News</title><link>https://example.com/$i</link>"
                ."<description>Short excerpt</description><c:encoded><![CDATA[$body]]></c:encoded></item>";
        }
        $posts = (new RssParser())->parseRssDataToPosts($xml.'</channel></rss>');
        DB::transaction(fn () => iterator_to_array((new FeedPostStore())->store($this->feed, $posts)));
    }

    public function test_rss_text_is_inert_and_stored_separately_without_changing_identity(): void
    {
        $this->import(<<<'HTML'
            <p onclick="track()">Long &amp; <b>safe</b></p>
            <script>alert(1)</script><style>@import 'evil'</style><svg><text>secret</text></svg>
            <form><input><button>pay</button></form><iframe src="https://example.invalid/">bad</iframe>
            <img src="https://tracker.invalid/pixel"><p><a href="javascript:alert(1)">Label</a></p>
            HTML);
        $this->assertSame("Long & safe\n\nLabel", DB::table('post_content')->value('body_text'));
        $before = $this->feed->posts()->firstOrFail();
        $this->assertSame('Short excerpt', $before->description);
        $this->assertSame('entry-1', $before->guid);
        $this->import('<p>New edition</p>');
        $this->import('');
        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('post_content', ['post_id' => $before->id, 'body_text' => 'New edition']);
        $this->assertSame(strlen('New edition'), DB::table('reading_storage')->value('bytes'));
        $this->assertSame($before->published_at, $before->fresh()->published_at);
        Http::assertNothingSent();
    }

    public function test_atom_text_html_xhtml_external_and_unsupported_formats(): void
    {
        $parser = new RssParser();
        foreach ([
            ['type="html"', '&lt;p&gt;First&lt;/p&gt;&lt;p&gt;Second&lt;/p&gt;', "First\n\nSecond"],
            ['type="text"', 'The value is &lt; 5', 'The value is < 5'],
            ['type="xhtml"', '<div xmlns="http://www.w3.org/1999/xhtml"><p>Body</p><script>bad()</script></div>', 'Body'],
            ['type="xhtml"', '<x:div xmlns:x="http://www.w3.org/1999/xhtml"><x:script>no</x:script><x:p>Yes</x:p></x:div>', 'Yes'],
            ['src="https://tracker.invalid/page"', '', null],
            ['type="image/png"', 'binary', null],
        ] as [$attrs, $content, $expected]) {
            $xml = '<feed xmlns="http://www.w3.org/2005/Atom"><entry><title>A</title><id>x</id>'
                .'<link href="https://example.com/post"/><summary>Short</summary>'
                ."<content $attrs>$content</content></entry></feed>";
            $post = $parser->parseRssDataToPosts($xml)[0];
            $this->assertSame('Short', $post->description);
            $this->assertSame($expected, $post->readingContent?->text);
        }
        Http::assertNothingSent();
    }

    public function test_utf8_refresh_and_total_budgets_and_cascade_accounting(): void
    {
        $this->import('a'.str_repeat('🌱', 9000));
        $value = DB::table('post_content')->first();
        $this->assertTrue(mb_check_encoding($value->body_text, 'UTF-8'));
        $this->assertSame(32765, strlen($value->body_text));
        $this->assertSame(1, $value->truncated);
        $this->import(str_repeat('x', 32768), 34);
        $this->assertDatabaseCount('posts', 34);
        $this->assertDatabaseCount('post_content', 32);
        $this->assertSame(1048576, DB::table('reading_storage')->value('bytes'));
        config(['rssplus.reader.storage_bytes' => 1048576]);
        $this->import(str_repeat('x', 32768), 34);
        $this->assertDatabaseCount('post_content', 32);
        config(['rssplus.reader.storage_bytes' => 2097152]);
        $this->import(str_repeat('x', 32768), 34);
        $this->assertDatabaseCount('post_content', 34);
        $this->feed->posts()->delete();
        $this->assertSame(0, DB::table('reading_storage')->value('bytes'));
        config(['rssplus.reader.storage_bytes' => 0]);
        $this->import('Should not store');
        $this->assertDatabaseCount('post_content', 0);
    }

    public function test_private_content_on_demand_and_archived_snapshot_fallback(): void
    {
        $this->import('Private extended text');
        $article = self::ROOT.'/article/posts/1';
        $saved = self::ROOT.'/article/saves/1';
        $this->getJson($article)->assertUnauthorized();
        $this->getJson($saved)->assertUnauthorized();
        $this->get('https://localhost/', ['X-Inertia' => 'true'])->assertOk()->assertDontSee('Private extended text');
        config(['rssplus.reader.public' => false]);
        $this->getJson($article)->assertUnauthorized();
        $this->login();
        $this->get(self::ROOT, ['X-Inertia' => 'true'])->assertOk()->assertDontSee('Private extended text')
            ->assertJsonPath('props.navigation.preferences.markOnOpen', false);
        $this->getJson($article)->assertJsonPath('text', 'Private extended text')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('reader_reads', 0);
        $this->patchJson(self::ROOT.'/preferences', ['markOnOpen' => true, 'readingFont' => 'serif', 'readingWidth' => 'wide'])->assertOk();
        $this->patchJson(self::ROOT.'/preferences', ['readingWidth' => '100vh'])->assertUnprocessable();
        $this->patchJson(self::ROOT.'/posts/1/state', ['bookmarked' => true])->assertOk();
        $this->getJson($saved)->assertJsonPath('text', 'Private extended text');
        $this->assertSame('Short excerpt', DB::table('reader_saves')->value('excerpt'));
        file_put_contents($this->file, '');
        Auth::forgetGuards();
        $this->app->forgetInstance(ConfiguredFeedProvider::class);
        $this->getJson($article)->assertNotFound();
        $this->getJson($saved)->assertJsonPath('text', 'Short excerpt')->assertJsonPath('source', 'snapshot');
        $this->feed->posts()->delete();
        $this->getJson($saved)->assertJsonPath('text', 'Short excerpt');
        $this->getJson(self::ROOT.'/article/saves/2')->assertNotFound();
    }

    public function test_older_article_has_excerpt_and_can_gain_content_on_refresh(): void
    {
        $this->import('');
        $this->login();
        $this->getJson(self::ROOT.'/article/posts/1')->assertJsonPath('source', 'excerpt')->assertJsonPath('text', 'Short excerpt');
        $this->import('Full entry text');
        $this->getJson(self::ROOT.'/article/posts/1')->assertJsonPath('text', 'Full entry text');
    }
}
