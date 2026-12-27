<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeedProvider;
use App\Config\FeedConfigStore;
use App\Jobs\RefreshFeedJob;
use App\Models\Feed;
use App\Models\Post;
use App\Rss\Http\DnsResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class OpmlTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/manage/feeds/opml';
    private const ORIGINAL = "# keep comment\n-https://example.com/old Old_Name[#abc] #Keep";
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = tempnam(sys_get_temp_dir(), 'rssplus-opml-');
        file_put_contents($this->path, self::ORIGINAL);
        config([
            'app.config_file' => $this->path,
            'rssplus.admin.enabled' => true,
            'rssplus.admin.allow_http' => true,
            'rssplus.admin.username' => 'admin',
            'rssplus.admin.password_hash' => password_hash('test', PASSWORD_BCRYPT, ['cost' => 4]),
        ]);
        $this->app->instance(DnsResolver::class, new class extends DnsResolver {
            public function addresses(string $host): array
            {
                throw new \LogicException('OPML must not resolve hosts.');
            }
        });
    }

    protected function tearDown(): void
    {
        foreach ([$this->path, $this->path . '.lock', $this->path . '.0', $this->path . '.1'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function authAdmin(): void
    {
        $this->withServerVariables(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'test']);
    }

    private function upload(string $xml, array $save = []): TestResponse
    {
        return $this->post(self::URL . ($save ? '/import' : '/preview'), [
            'file' => UploadedFile::fake()->createWithContent('subscriptions.opml', $xml),
        ] + $save, ['Accept' => 'application/json']);
    }

    public function test_every_route_requires_authentication(): void
    {
        $this->get(self::URL)->assertUnauthorized();
        $this->post(self::URL . '/preview')->assertUnauthorized();
        $this->post(self::URL . '/import')->assertUnauthorized();
    }

    public function test_feedly_folders_duplicates_selection_and_existing_data(): void
    {
        $this->authAdmin();
        Queue::fake();
        $feed = Feed::forSubscription('https://example.com/old');
        $post = Post::factory()->create(['feed_id' => $feed->id, 'thumbnail' => 'original.jpg']);
        $before = $post->refresh()->getAttributes();
        $xml = <<<'XML'
        <opml version="1.0"><head><title>Feedly</title></head><body>
          <outline text="Daily reading"><outline title="Économie">
            <outline type="rss" text="Art &amp; &quot;Design&quot;" xmlUrl="https://example.org/a?x=1&amp;y=2" htmlUrl="https://example.org"/>
          </outline></outline>
          <outline text="Other"><outline xmlUrl="https://EXAMPLE.org:443/a?x=1&amp;y=2#fragment"/></outline>
          <outline text="Overwrite" xmlUrl="https://EXAMPLE.COM/old"/>
          <outline text="Private" xmlUrl="http://127.0.0.1/secret"/>
          <outline title="Skip" xmlUrl="https://example.org/a?x=2&amp;y=2"/>
        </body></opml>
        XML;
        $preview = $this->upload($xml)->assertOk()->json();
        $this->assertSame(['ready', 'duplicate', 'existing', 'invalid', 'ready'], array_column($preview['rows'], 'status'));
        $this->assertSame(['#Daily-reading', '#Économie', '#Other'], $preview['rows'][0]['tags']);
        $this->assertSame(self::ORIGINAL, file_get_contents($this->path));
        $save = ['token' => $preview['token'], 'selected' => ['0', '1', '2', '3']];
        $this->upload($xml . ' ', $save)->assertUnprocessable();
        $this->upload($xml, ['selected' => ['99']] + $save)->assertUnprocessable();
        $this->assertSame(self::ORIGINAL, file_get_contents($this->path));
        $result = $this->upload($xml, $save)->assertOk()->json('rows');
        $this->assertSame(['imported', 'duplicate', 'existing', 'invalid', 'skipped'], array_column($result, 'status'));
        $this->upload($xml, $save)->assertJsonPath('rows.0.status', 'existing');
        $this->assertSame(self::ORIGINAL . "\nhttps://example.org/a?x=1&y=2 Art_&_\"Design\" #Daily-reading #Économie #Other\n",
            file_get_contents($this->path));
        $this->assertSame($before, $post->fresh()->getAttributes());
        $this->assertDatabaseCount('feeds', 1);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_opml_two_categories_and_round_trip_extensions(): void
    {
        $this->authAdmin();
        $xml = '<opml version="2.0"><body><outline type="atom" title="Rock &amp; Roll" '
            . 'category="/Media/Music,Radio" xmlUrl="https://example.org/show?a=1&amp;b=2"/></body></opml>';
        $token = $this->upload($xml)->assertJsonPath('rows.0.tags', ['#Media', '#Music', '#Radio'])->json('token');
        $this->upload($xml, ['token' => $token, 'selected' => ['0']])->assertOk();
        $store = app(FeedConfigStore::class);
        $before = $store->read()->toString();
        $export = $this->get(self::URL)->assertOk()->assertDownload('rss-plus.opml')->getContent();
        $this->assertStringContainsString('category="Media,Music,Radio"', $export);
        $this->assertStringContainsString('Rock &amp; Roll', $export);
        file_put_contents($this->path, '');
        $token = $this->upload($export)->assertOk()->json('token');
        $this->upload($export, ['token' => $token, 'selected' => ['0', '1']])->assertOk();
        $this->assertSame($before, $store->read()->toString());
        $this->assertSame($export, $this->get(self::URL)->getContent());
    }

    public function test_unsafe_or_excessive_documents_fail_closed(): void
    {
        $this->authAdmin();
        $empty = '<opml version="2.0"><body/></opml>';
        foreach ([
            '<!DOCTYPE opml>' . $empty,
            '<!DOCTYPE opml SYSTEM "https://example.org/dtd">' . $empty,
            '<!DOCTYPE opml [<!ENTITY x SYSTEM "file:///missing">]><opml version="2.0"><body>&x;</body></opml>',
            '<opml version="2.0"><body></opml>', '<rss/>', '<opml version="3.0"><body/></opml>',
            '<opml version="1.0"/>', str_repeat(' ', 1048576) . $empty,
            '<opml version="2.0"><body>' . str_repeat('<outline>', 13) . str_repeat('</outline>', 13) . '</body></opml>',
            '<opml version="2.0"><body>' . str_repeat('<outline xmlUrl="bad"/>', 501) . '</body></opml>',
        ] as $xml) {
            $this->upload($xml)->assertUnprocessable();
            $this->upload($xml, ['selected' => ['0'], 'token' => str_repeat('x', 64)])->assertUnprocessable();
        }
        $this->assertSame(self::ORIGINAL, file_get_contents($this->path));
    }

    public function test_non_public_and_malformed_urls_are_redacted_and_config_injection_is_prevented(): void
    {
        $this->authAdmin();
        $urls = ['file:///secret', 'https://user:secret@example.com/', 'http://[::1]/secret',
            'http://192.168.1.1/', 'http://local/', 'http://0x7f000001/', 'https://example.org/&#10;other'];
        $xml = '<opml version="2.0"><body>';
        foreach ($urls as $url) {
            $xml .= '<outline type="rss" xmlUrl="' . $url . '"/>';
        }
        $xml .= '<outline text="Title&#10;https://evil.example/feed [test]" xmlUrl="https://example.com/safe"/></body></opml>';
        $preview = $this->upload($xml)->assertOk()->assertDontSee('secret')->json();
        $this->assertCount(7, array_filter($preview['rows'], fn ($row) => $row['status'] === 'invalid'));
        $this->upload($xml, ['selected' => ['7'], 'token' => $preview['token']])->assertOk();
        $this->assertCount(2, app(FeedConfigStore::class)->read()->getFeedUrls());
    }

    public function test_bulk_initial_refreshes_are_bounded(): void
    {
        Queue::fake();
        $provider = new ConfiguredFeedProvider();
        $provider->loadFromString(implode("\n", array_map(fn ($i) => "https://example.com/$i Test", range(1, 25))));
        $this->assertSame(10, $provider->getAll()->reloadOutdatedFeeds());
        Queue::assertPushed(RefreshFeedJob::class, 10);
    }

    public function test_two_simultaneous_imports_recheck_under_the_same_lock(): void
    {
        $workers = [];
        try {
            foreach ([0, 1] as $number) {
                $worker = new Process([
                    PHP_BINARY, base_path('tests/Support/concurrent-opml.php'), $this->path, (string) $number,
                ]);
                $worker->start();
                $workers[] = $worker;
            }
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput() . $worker->getOutput());
            }
            $contents = file_get_contents($this->path);
            $this->assertStringStartsWith(self::ORIGINAL . "\n", $contents);
            foreach (['shared', '0', '1'] as $suffix) {
                $this->assertSame(1, substr_count($contents, "https://example.org/$suffix "));
            }
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
        }
    }
}
