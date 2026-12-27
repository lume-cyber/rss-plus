<?php

namespace Tests\Feature;

use App\Models\Feed;
use App\Models\Post;
use App\Models\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ReaderAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_setup_is_interactive_and_unique_and_reset_replaces_the_hash(): void
    {
        $secret = bin2hex(random_bytes(20));
        $this->artisan('rss:reader create --no-interaction')->assertFailed();
        $this->artisan('rss:reader create')->expectsQuestion('Reader username', 'Invalid Name')->assertFailed();
        $this->artisan('rss:reader create')->expectsQuestion('Reader username', 'Alex')
            ->expectsQuestion('New password', 'short')->assertFailed();
        $this->artisan('rss:reader create')->expectsQuestion('Reader username', 'Alex')
            ->expectsQuestion('New password', $secret)->expectsQuestion('Confirm password', 'different')->assertFailed();
        $this->assertDatabaseCount('readers', 0);
        $this->artisan('rss:reader create')->expectsQuestion('Reader username', 'Alex')
            ->expectsQuestion('New password', $secret)->expectsQuestion('Confirm password', $secret)
            ->doesntExpectOutputToContain($secret)->assertSuccessful();
        $reader = Reader::query()->sole();
        $this->assertSame('alex', $reader->username);
        $this->assertTrue(Hash::check($secret, $reader->password_hash));
        $this->assertStringNotContainsString($reader->password_hash, $reader->toJson());
        $this->artisan('rss:reader create')->assertFailed();
        $this->artisan('rss:reader revoke')->assertSuccessful();
        $this->assertSame(2, $reader->refresh()->auth_version);
        $this->artisan('rss:reader disable')->expectsConfirmation('Disable reader access until a password reset?', 'yes')->assertSuccessful();
        $this->assertNotNull($reader->refresh()->disabled_at);
        $next = bin2hex(random_bytes(20));
        $this->artisan('rss:reader reset')->expectsQuestion('New password', $next)
            ->expectsQuestion('Confirm password', $next)->doesntExpectOutputToContain($next)->assertSuccessful();
        $this->assertSame(4, $reader->refresh()->auth_version);
        $this->assertNull($reader->disabled_at);
        $this->assertTrue(Hash::check($next, $reader->password_hash));
        $this->assertFalse(Hash::check($secret, $reader->password_hash));
        $this->artisan('rss:reader status')->assertSuccessful();
    }

    public function test_upgrade_preserves_existing_rows_and_enforces_one_profile(): void
    {
        $migration = require database_path('migrations/2026_12_27_000001_create_readers.php');
        $migration->down();
        $feed = Feed::factory()->create();
        $post = Post::factory()->create(['feed_id' => $feed->id, 'thumbnail' => 'thumbs/1/1.png']);
        $before = [$feed->refresh()->getAttributes(), $post->refresh()->getAttributes()];
        $migration->up();
        $this->assertSame($before, [$feed->refresh()->getAttributes(), $post->refresh()->getAttributes()]);
        $this->assertDatabaseCount('readers', 0);
        $this->assertSame('ok', DB::selectOne('PRAGMA integrity_check')->integrity_check);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('readers')->insert(['id' => 2, 'username' => 'other', 'password_hash' => 'invalid']);
    }
}
