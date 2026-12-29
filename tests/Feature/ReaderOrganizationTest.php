<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeedProvider;
use App\Models\Feed;
use App\Models\Post;
use App\Models\Reader;
use App\Rss\PostPruner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ReaderOrganizationTest extends TestCase
{
    use RefreshDatabase;

    private const ROOT = 'https://localhost/reader';
    private string $file;
    private Feed $feed;
    private string $password;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->file = tempnam(sys_get_temp_dir(), 'rss-library-');
        file_put_contents($this->file, "https://example.com/a A #News\nhttps://example.com/b B #Other\n-https://example.com/c C #Hidden");
        config(['rssplus.reader.enabled' => true, 'app.config_file' => $this->file]);
        $this->feed = Feed::forSubscription('https://example.com/a');
        $this->password = bin2hex(random_bytes(18));
        Reader::query()->forceCreate(['id' => 1, 'username' => 'reader', 'password_hash' => Hash::make($this->password)]);
    }

    protected function tearDown(): void
    {
        unlink($this->file);
        parent::tearDown();
    }

    private function login(): void
    {
        $this->post(self::ROOT.'/login', ['username' => 'reader', 'password' => $this->password])->assertStatus(303);
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function article(array $fields = []): Post
    {
        return Post::factory()->create($fields + [
            'feed_id' => $this->feed->id, 'title' => 'Story', 'description' => 'Test 100%',
            'published_at' => now()->timestamp, 'guid' => bin2hex(random_bytes(12)),
        ]);
    }

    private function library(string $path = ''): array
    {
        Auth::forgetGuards();
        $this->app->forgetInstance(ConfiguredFeedProvider::class);
        return $this->get(self::ROOT.$path, ['X-Inertia' => 'true'])
            ->assertOk()->assertJsonPath('component', 'Reader')->json('props');
    }

    public function test_folder_membership_counts_order_and_safe_deletion(): void
    {
        $this->login();
        $a = $this->article();
        $this->article(['title' => 'Second']);
        $b = Feed::forSubscription('https://example.com/b');
        $this->article(['feed_id' => $b->id]);
        $this->article(['feed_id' => Feed::forSubscription('https://example.com/c')->id]);
        $url = self::ROOT.'/folders';
        $this->postJson($url, ['name' => 'News', 'feeds' => [$this->feed->id, $b->id], 'layout' => 'list'])->assertOk();
        $this->postJson($url, ['name' => 'Overlap', 'feeds' => [$this->feed->id], 'layout' => 'grid'])->assertOk();
        $this->postJson($url, ['name' => 'News'])->assertUnprocessable();
        $this->postJson($url, ['name' => 'Invalid', 'feeds' => [9999]])->assertUnprocessable();
        $this->patchJson($url.'/1', ['feeds' => [$b->id, $b->id]])->assertUnprocessable();
        $nav = $this->library()['navigation'];
        $this->assertSame([3, 2], array_column($nav['folders'], 'count'));
        $this->assertSame(3, $nav['counts']['all']);
        $this->assertSame(1, $nav['unfiled']);
        $this->assertCount(1, $this->library('/folder/unfiled')['posts']);
        $this->assertSame('list', $this->library('/folder/1')['navigation']['layout']);
        $this->assertNull($this->library('/f/'.$this->feed->id)['navigation']['layout']);
        $this->patchJson($url.'/2', ['move' => 'up', 'name' => 'Shared', 'collapsed' => true])->assertOk();
        $nav = $this->library('/f/'.$this->feed->id)['navigation'];
        $this->assertNull($nav['layout']);
        $this->assertSame('grid', $this->library('/folder/2')['navigation']['layout']);
        $this->assertSame('Shared', $nav['folders'][0]['name']);
        $this->assertTrue($nav['folders'][0]['collapsed']);
        $this->patchJson(self::ROOT.'/preferences', ['layout' => 'card', 'feed' => $this->feed->id, 'override' => 'compact'])->assertOk();
        $this->assertSame('compact', $this->library('/f/'.$this->feed->id)['navigation']['layout']);
        $this->patchJson(self::ROOT.'/preferences', ['feed' => $this->feed->id, 'override' => null])->assertOk();
        $this->assertSame('card', $this->library('/f/'.$this->feed->id)['navigation']['layout']);
        $this->patchJson(self::ROOT.'/posts/'.$a->id.'/state', ['read' => true, 'bookmarked' => true])->assertOk();
        $scope = $this->library('/folder/1?view=unread&query=Story');
        $this->assertCount(1, $scope['posts']);
        $this->assertSame(1, $scope['navigation']['counts']['unread']);
        $this->assertSame(0, $scope['navigation']['counts']['bookmarks']);
        $this->assertSame([0, 1], array_column($scope['navigation']['folders'], 'count'));
        $this->postJson(self::ROOT.'/mark-read', ['confirmed' => true, 'selection' => $scope['library']['selection']])
            ->assertJsonPath('marked', 1);
        $this->patchJson(self::ROOT.'/posts/'.$a->id.'/state', ['read' => false])->assertOk();
        $this->assertSame(1, $this->library()['navigation']['counts']['bookmarks']);
        $this->patchJson($url.'/2', ['feeds' => [$b->id]])->assertOk();
        $this->assertCount(1, $this->library('/folder/2')['posts']);
        $this->deleteJson($url.'/1')->assertOk();
        $this->deleteJson($url.'/2')->assertOk();
        $this->assertCount(4, $this->library('/folder/unfiled')['posts']);
        $this->assertCount(2, $this->library('/t/News')['posts']);
        $this->assertSame('card', $this->library('/f/'.$this->feed->id)['navigation']['layout']);
        $this->assertDatabaseCount('reader_folder_feeds', 0);
        $this->assertDatabaseCount('reader_saves', 1);
    }

    public function test_local_day_boundaries_and_refresh_revision(): void
    {
        foreach ([['2026-03-08', 23], ['2026-11-01', 25]] as [$day, $hours]) {
            $this->travelTo(now()->parse($day.' 23:59:50 America/Toronto'));
            $this->login();
            $this->patchJson(self::ROOT.'/preferences', ['timezone' => 'America/Toronto'])->assertOk();
            $start = now('America/Toronto')->startOfDay()->timestamp;
            $end = $start + $hours * 3600;
            foreach ([$start - 1, $start, $end - 1, $end] as $time) {
                $this->article(['published_at' => $time]);
            }
            $page = $this->library('?view=today');
            $this->assertSame([$end - 1, $start], array_column($page['posts'], 'published_at'));
            $this->assertSame(2, $page['navigation']['counts']['today']);
            $this->assertSame($start, $this->getJson(self::ROOT.'/library/version')->json('day'));
            $this->travelTo(now()->setTimestamp($end));
            $this->assertSame($end, $this->getJson(self::ROOT.'/library/version')->json('day'));
        }
        $version = $this->library()['library']['version'];
        $this->article();
        DB::table('feeds')->where('id', $this->feed->id)->update(['last_fetched_at' => time()]);
        Auth::forgetGuards();
        $this->assertGreaterThan($version, $this->getJson(self::ROOT.'/library/version')->json('version'));
        $this->assertSame(9, $this->library()['navigation']['counts']['all']);
    }

    public function test_preferences_and_ascending_cursor_persist(): void
    {
        $this->login();
        $url = self::ROOT.'/preferences';
        foreach ([['timezone' => '+04:00'], ['theme' => 'pink'], ['layout' => 'invalid'], ['feed' => 999, 'override' => 'card']] as $data) {
            $this->patchJson($url, $data)->assertUnprocessable();
        }
        $prefs = ['layout' => 'compact', 'theme' => 'dark', 'density' => 'dense', 'size' => 'large',
            'thumbnails' => false, 'sidebar' => false, 'order' => 'oldest'];
        $this->patchJson($url, $prefs)->assertOk();
        $this->patchJson($url, ['timezone' => 'Asia/Tokyo'])->assertOk();
        $this->freezeTime();
        for ($i = 1; $i <= 101; $i++) {
            $this->article();
        }
        $first = $this->library();
        foreach ($prefs as $key => $value) {
            $this->assertSame($value, $first['navigation']['preferences'][$key]);
        }
        $this->assertSame(range(1, 100), array_column($first['posts'], 'id'));
        $this->article();
        $second = $this->library('?page=2&cursor='.urlencode($first['next']));
        $this->assertSame([101], array_column($second['posts'], 'id'));
        $previous = $this->library('?cursor='.urlencode($second['previous']));
        $this->assertSame(range(1, 100), array_column($previous['posts'], 'id'));
    }

    public function test_cached_counts_reconcile_after_every_library_change(): void
    {
        $this->login();
        $old = $this->article(['published_at' => now()->subDays(40)->timestamp, 'title' => 'Archived']);
        $current = $this->article(['title' => 'Visible']);
        $counts = fn ($path = '') => $this->library($path)['navigation']['counts'];
        $this->assertSame(2, $counts()['all']);
        DB::enableQueryLog();
        $this->assertSame(1, $counts('?view=today')['today']);
        $this->assertStringNotContainsString('as today', implode(' ', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();
        $this->assertSame(1, $counts('?query=Visible')['all']);
        $this->assertStringNotContainsString('Visible', serialize(Cache::get('reader:counts:v1:1')));
        $this->assertSame(0, $counts('?query=missing')['all']);
        $this->assertSame(2, $counts()['all']);
        $url = self::ROOT.'/posts/'.$current->id.'/state';
        $this->patchJson($url, ['read' => true, 'later' => true])->assertOk();
        $this->assertSame(1, $counts()['all']);
        $this->assertSame(0, $counts()['later']);
        $this->patchJson($url, ['read' => false])->assertOk();
        $this->assertSame(1, $counts()['later']);

        DB::transaction(function () {
            DB::table('feeds')->where('id', $this->feed->id)->update(['last_fetched_at' => time()]);
            $this->article();
        });
        $this->assertSame(3, $counts()['all']);
        $this->postJson(self::ROOT.'/folders', ['name' => 'Test', 'feeds' => [$this->feed->id]])->assertOk();
        $this->assertSame(3, $counts('/folder/1')['all']);
        $this->patchJson(self::ROOT.'/folders/1', ['feeds' => []])->assertOk();
        $this->assertSame(0, $counts('/folder/1')['all']);
        $this->assertSame(3, $counts('/folder/unfiled')['all']);
        $this->assertSame(1, app(PostPruner::class)->prune(30));
        $this->assertDatabaseMissing('posts', ['id' => $old->id]);
        $this->assertSame(2, $counts()['all']);
        $selection = $this->library()['library']['selection'];
        $this->postJson(self::ROOT.'/mark-read', ['selection' => $selection, 'confirmed' => true])
            ->assertJsonPath('marked', 2);
        $this->assertSame(0, $counts()['all']);
        $this->assertSame(0, $counts()['later']);
    }

    public function test_failed_prune_revision_rolls_back_the_deletion(): void
    {
        $this->login();
        $post = $this->article(['published_at' => now()->subDays(40)->timestamp]);
        $this->assertSame(1, $this->library()['navigation']['counts']['all']);
        DB::statement("CREATE TEMP TRIGGER interrupt_prune BEFORE UPDATE OF library_version ON readers
            BEGIN SELECT RAISE(ABORT, 'interrupted'); END");
        try {
            app(PostPruner::class)->prune(30);
            $this->fail('Expected an interrupted revision');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsString('interrupted', $e->getMessage());
        } finally {
            DB::statement('DROP TRIGGER interrupt_prune');
        }
        $this->assertDatabaseHas('posts', ['id' => $post->id]);
        $this->assertSame(1, $this->library()['navigation']['counts']['all']);
    }

    public function test_private_organization_requires_session_and_csrf(): void
    {
        $this->postJson(self::ROOT.'/folders')->assertUnauthorized();
        $this->patchJson(self::ROOT.'/preferences')->assertUnauthorized();
        $this->deleteJson(self::ROOT.'/folders/1')->assertUnauthorized();
        $this->getJson(self::ROOT.'/folder/unfiled')->assertUnauthorized();
        $this->login();
        $this->postJson(self::ROOT.'/folders', ['name' => 'Private test'])->assertOk();
        $this->get('https://localhost/', ['X-Inertia' => 'true'])->assertJsonMissingPath('props.navigation')
            ->assertDontSee('Private test');
        $this->app->detectEnvironment(fn () => 'production');
        $this->postJson(self::ROOT.'/folders')->assertStatus(419);
        $this->patchJson(self::ROOT.'/preferences')->assertStatus(419);
        $this->deleteJson(self::ROOT.'/folders/1')->assertStatus(419);
    }
}
