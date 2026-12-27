<?php

namespace Tests\Feature;

use App\Config\ConfiguredFeedProvider;
use App\Models\Feed;
use App\Models\Post;
use App\Models\Reader;
use App\Rss\PostPruner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class PersonalLibraryTest extends TestCase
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

    public function test_independent_transitions_today_recent_order_and_idempotence(): void
    {
        $this->freezeTime();
        $this->login();
        $a = $this->article();
        $b = $this->article(['published_at' => today()->subDay()->timestamp]);
        $this->assertCount(2, $this->library('?view=unread')['posts']);
        $this->assertSame([$a->id], array_column($this->library('?view=today')['posts'], 'id'));
        $path = self::ROOT."/posts/$a->id/state";
        $this->patchJson($path, ['read' => true, 'bookmarked' => true])->assertOk();
        $this->travel(5)->seconds();
        $this->patchJson(self::ROOT."/posts/$b->id/state", ['read' => true])->assertOk();
        $this->patchJson($path, ['later' => true])->assertJsonPath('bookmarked', true);
        $this->patchJson($path, ['read' => true, 'later' => true])->assertOk();
        Auth::forgetGuards();
        $this->assertSame(3, $this->getJson(self::ROOT.'/library/version')->json('version'));
        $this->assertSame([$b->id, $a->id], array_column($this->library('?view=recent')['posts'], 'id'));
        $this->assertCount(0, $this->library('?view=unread')['posts']);
        $this->patchJson($path, ['read' => false])->assertJsonPath('read', false);
        $this->assertSame([$a->id], array_column($this->library('?view=unread')['posts'], 'id'));
        $this->assertCount(1, $this->library('?view=bookmarks')['posts']);
        $this->assertCount(1, $this->library('?view=later')['posts']);
        $this->patchJson($path, ['later' => false])->assertJsonPath('bookmarked', true);
        $this->assertCount(0, $this->library('?view=later')['posts']);
        $this->patchJson($path, ['bookmarked' => false])->assertJsonPath('saveId', null);
        $this->assertDatabaseCount('reader_saves', 0);
    }

    public function test_confirmed_bulk_is_bound_to_filter_and_snapshot_across_pages(): void
    {
        $this->login();
        for ($i = 0; $i < 104; $i++) {
            $this->article();
        }
        $this->article(['description' => 'No match']);
        $this->article(['published_at' => today()->addDay()->timestamp]);
        $this->article(['feed_id' => Feed::forSubscription('https://example.com/b')->id]);
        $this->article(['feed_id' => Feed::forSubscription('https://example.com/c')->id]);
        $url = '/t/News?view=unread&query=100%25';
        $first = $this->library($url);
        $this->assertCount(100, $first['posts']);
        $this->article(['published_at' => today()->subDay()->timestamp]);
        $second = $this->library($url.'&page=2&cursor='.urlencode($first['next']));
        $this->assertCount(5, $second['posts']);
        $body = ['selection' => $second['library']['selection']];
        $bulk = self::ROOT.'/mark-read';
        $this->postJson($bulk, $body)->assertUnprocessable();
        $this->postJson($bulk, ['selection' => 'bad', 'confirmed' => true])->assertUnprocessable();
        $body['confirmed'] = true;
        $this->postJson($bulk, $body)->assertOk()->assertJsonPath('marked', 104);
        $this->postJson($bulk, $body)->assertOk()->assertJsonPath('marked', 0);
        $this->assertDatabaseCount('reader_reads', 104);
        $feed = $this->library('/f/'.$this->feed->id);
        $this->postJson($bulk, ['selection' => $feed['library']['selection'], 'confirmed' => true])->assertJsonPath('marked', 2);
        $all = $this->library();
        $this->postJson($bulk, ['selection' => $all['library']['selection'], 'confirmed' => true])->assertJsonPath('marked', 1);
        $this->travel(16)->minutes();
        $this->postJson($bulk, $body)->assertStatus(409);
    }

    public function test_saved_copies_survive_unsubscribe_pruning_and_feed_deletion(): void
    {
        $this->login();
        $post = $this->article(['published_at' => now()->subDays(60)->timestamp,
            'description' => str_repeat('é', 4096), 'url' => 'https://name:pass@example.com/private']);
        $path = self::ROOT."/posts/$post->id/state";
        $id = $this->patchJson($path, ['bookmarked' => true, 'later' => true, 'read' => true])->assertOk()->json('saveId');
        $post->update(['title' => 'Revised']);
        file_put_contents($this->file, '');
        $this->patchJson($path, ['read' => false])->assertNotFound();
        $copy = $this->library('?view=later')['posts'][0];
        $this->assertTrue($copy['archived']);
        $this->assertSame('Story', $copy['title']);
        $this->assertNull($copy['url']);
        $this->assertSame(4096, strlen($copy['description']));
        $this->assertSame(1, app(PostPruner::class)->prune(30));
        $this->feed->delete();
        $this->assertDatabaseCount('reader_reads', 0);
        $this->assertDatabaseHas('reader_saves', ['id' => $id, 'post_id' => null]);
        $this->assertSame($copy, $this->library('?view=bookmarks')['posts'][0]);
        $this->patchJson(self::ROOT."/saves/$id", ['later' => false])->assertJsonPath('bookmarked', true);
        $this->patchJson(self::ROOT."/saves/$id", ['read' => true])->assertNotFound();
        $this->assertDatabaseCount('reader_saves', 1);
        $this->patchJson(self::ROOT."/saves/$id", ['bookmarked' => false])->assertOk();
        $this->assertDatabaseCount('reader_saves', 0);
    }

    public function test_boundaries_and_no_private_state_on_public_pages(): void
    {
        $post = $this->article();
        $path = self::ROOT."/posts/$post->id/state";
        $this->patchJson($path, ['read' => true])->assertUnauthorized();
        $this->patchJson(self::ROOT.'/saves/1', ['later' => true])->assertUnauthorized();
        $this->postJson(self::ROOT.'/mark-read')->assertUnauthorized();
        $this->getJson(self::ROOT.'/library/version')->assertUnauthorized();
        $this->login();
        foreach ([[], ['read' => 'false'], ['reader_id' => 1, 'read' => true], ['excerpt' => 'arbitrary']] as $invalid) {
            $this->patchJson($path, $invalid)->assertUnprocessable();
        }
        $this->patchJson($path, ['bookmarked' => true])->assertOk();
        $this->get('https://localhost/?view=bookmarks', ['X-Inertia' => 'true'])->assertOk()
            ->assertJsonMissingPath('props.library')->assertJsonMissingPath('props.posts.0.state');
        $this->app->detectEnvironment(fn () => 'production');
        $this->patchJson($path, ['read' => true])->assertStatus(419);
        $this->postJson(self::ROOT.'/mark-read')->assertStatus(419);
        $this->patchJson(self::ROOT.'/saves/1', ['later' => false])->assertStatus(419);
    }

    public function test_saved_pagination_is_stable_with_ties_and_uses_a_bounded_query_count(): void
    {
        $this->login();
        $this->freezeTime();
        for ($i = 0; $i < 101; $i++) {
            $post = $this->article();
            DB::table('reader_saves')->insert(['post_id' => $post->id, 'reader_id' => 1, 'source_name' => 'A',
                'source_feed_id' => $this->feed->id, 'title' => 'Entry', 'excerpt' => 'Archive', 'published_at' => time(),
                'published_at_is_estimated' => 0, 'bookmarked_at' => now()->timestamp]);
        }
        DB::enableQueryLog();
        $first = $this->library('?view=bookmarks');
        $this->assertLessThan(12, count(DB::getQueryLog()));
        $last = $this->library('?view=bookmarks&page=2&cursor='.urlencode($first['next']));
        $this->assertCount(1, $last['posts']);
        $this->assertNotContains($last['posts'][0]['id'], array_column($first['posts'], 'id'));
        $this->postJson(self::ROOT.'/mark-read', ['confirmed' => true, 'selection' => $first['library']['selection']])
            ->assertOk()->assertJsonPath('marked', 101);
    }
}
