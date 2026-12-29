<?php

namespace Tests\Feature;

use App\Models\Feed;
use App\Models\Post;
use App\Models\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class ReaderAccessTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://localhost';
    private const URL = 'https://example.com/reader.xml';
    private string $password;
    private string $configFile;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->password = bin2hex(random_bytes(18));
        $this->configFile = tempnam(sys_get_temp_dir(), 'reader-');
        file_put_contents($this->configFile, self::URL." Reading #News\n");
        config(['app.config_file' => $this->configFile, 'rssplus.reader.enabled' => true]);
    }

    protected function tearDown(): void
    {
        unlink($this->configFile);
        parent::tearDown();
    }

    private function profile(): Reader
    {
        return Reader::query()->forceCreate(['id' => 1, 'username' => 'alex', 'password_hash' => Hash::make($this->password)]);
    }

    private function login(): void
    {
        $this->post(self::BASE.'/reader/login', ['username' => 'Alex', 'password' => $this->password])
            ->assertRedirect(self::BASE.'/reader')->assertStatus(303);
        $this->assertAuthenticated('reader');
        $this->withCookie(config('session.cookie'), session()->getId());
        Auth::forgetGuards();
    }

    public function test_defaults_leave_public_routes_and_admin_separate(): void
    {
        config(['rssplus.reader.enabled' => false]);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Posts')->missing('reader')->missing('loginEnabled'));
        $this->get('/reader')->assertNotFound();
        $this->get('/reader/login')->assertNotFound();
        $this->get('/reader/feed/1')->assertNotFound();
        $this->post('/reader/login')->assertNotFound();
        $this->get('/manage/feeds')->assertNotFound();
    }

    public function test_reader_cannot_administer_and_administrator_cannot_read_private_data(): void
    {
        config(['rssplus.reader.public' => false, 'rssplus.admin.enabled' => true,
            'rssplus.admin.username' => 'admin', 'rssplus.admin.password_hash' => Hash::make($this->password)]);
        $this->profile();
        $this->withServerVariables(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => $this->password]);
        $this->get(self::BASE.'/manage/feeds')->assertOk();
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
        $this->withServerVariables(['PHP_AUTH_USER' => '', 'PHP_AUTH_PW' => '']);
        $this->login();
        $this->get(self::BASE.'/manage/feeds')->assertUnauthorized();
        $this->get(self::BASE.'/manage/feeds/opml')->assertUnauthorized();
        $this->get(self::BASE.'/reader')->assertOk()->assertInertia(fn ($page) => $page->component('Reader')->where('reader.username', 'alex'));
        config(['rssplus.reader.public' => true]);
        $this->get(self::BASE.'/')->assertInertia(fn ($page) => $page->component('Posts')->missing('reader'));
    }

    public function test_private_mode_cannot_bypass_login_through_filters_status_or_thumbnails(): void
    {
        config(['rssplus.reader.enabled' => false, 'rssplus.reader.public' => false]);
        $this->get(self::BASE.'/reader/login')->assertOk();
        $feed = Feed::factory()->create(['url' => self::URL]);
        $post = Post::factory()->create(['feed_id' => $feed->id, 'title' => 'Private story']);
        $file = "thumbs/$feed->id/$post->id.png";
        $post->thumbnail = $file;
        $post->save();
        Storage::fake('public')->put($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        foreach (['/', '/t/News', '/f/'.urlencode(urlencode(self::URL)), '/reader', '/reader/t/News', '/reader/f/'.$feed->id] as $url) {
            $this->get(self::BASE.$url)->assertRedirect(self::BASE.'/reader/login')->assertDontSee('Private story');
        }
        $this->get(self::BASE.'/feed?url='.urlencode(self::URL))->assertNotFound();
        $this->getJson(self::BASE.'/reader/feed/'.$feed->id)->assertUnauthorized();
        $this->get(self::BASE.'/storage/'.$file)->assertNotFound();
        $this->get(self::BASE.'/reader', ['X-Inertia' => 'true'])->assertStatus(409);
        Queue::assertNothingPushed();
        $this->profile();
        $this->login();
        $response = $this->get(self::BASE.'/reader', ['X-Inertia' => 'true']);
        $response->assertOk()->assertJsonPath('props.posts.0.title', 'Private story')->assertJsonPath('encryptHistory', true);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->get(self::BASE.'/reader/t/News')->assertOk();
        $this->get(self::BASE.'/reader/f/'.$feed->id)->assertOk();
        $this->get(self::BASE.'/reader/f/9999')->assertNotFound();
        $this->getJson(self::BASE.'/reader/feed/'.$feed->id)->assertOk();
        $this->get(self::BASE.'/storage/'.$file)->assertOk()->assertHeader('Content-Type', 'image/png');
        file_put_contents($this->configFile, '');
        $this->get(self::BASE.'/storage/'.$file)->assertNotFound();
    }

    public function test_login_revocation_expiration_and_logout(): void
    {
        $reader = $this->profile();
        $page = $this->get(self::BASE.'/reader/login')->assertOk();
        $cookie = $page->getCookie(config('session.cookie'));
        $this->assertTrue($cookie->isSecure() && $cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->withCookie(config('session.cookie'), $cookie->getValue());
        $this->login();
        $this->assertNotSame($cookie->getValue(), session()->getId());
        $reader->increment('auth_version');
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
        $this->login();
        $this->travel(config('session.lifetime') + 1)->minutes();
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
        $this->login();
        $this->post(self::BASE.'/reader/logout')->assertRedirect(self::BASE.'/reader/login');
        $this->assertGuest('reader');
        Auth::forgetGuards();
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
    }

    public function test_reset_revokes_a_live_session_and_restores_a_disabled_profile(): void
    {
        $reader = $this->profile();
        $this->login();
        $reader->forceFill(['disabled_at' => time()])->save();
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
        $this->post(self::BASE.'/reader/login', ['username' => 'alex', 'password' => $this->password])->assertStatus(422);
        $next = bin2hex(random_bytes(18));
        $this->artisan('rss:reader reset --rename')->expectsQuestion('Reader username', 'Alex')
            ->expectsQuestion('New password', $next)->expectsQuestion('Confirm password', $next)->assertSuccessful();
        $this->post(self::BASE.'/reader/login', ['username' => 'alex', 'password' => $this->password])->assertStatus(422);
        $this->password = $next;
        $this->login();
        $this->artisan('rss:reader revoke')->assertSuccessful();
        $this->get(self::BASE.'/reader')->assertRedirect(self::BASE.'/reader/login');
    }

    public function test_failed_login_is_generic_and_throttled(): void
    {
        $this->profile();
        for ($i = 0; $i < 5; ++$i) {
            $this->post(self::BASE.'/reader/login', ['username' => 'ALEX', 'password' => 'incorrect'])
                ->assertStatus(422)->assertDontSee('incorrect');
        }
        $this->post(self::BASE.'/reader/login', ['username' => 'alex', 'password' => $this->password])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->assertGuest('reader');
        $this->travel(61)->seconds();
        $this->login();
    }

    public function test_only_explicit_direct_loopback_development_can_use_http(): void
    {
        $this->get('/reader/login')->assertForbidden();
        config(['rssplus.reader.allow_http' => true]);
        $this->get('/reader/login', ['X-Forwarded-Proto' => 'https'])->assertForbidden();
        $this->app->detectEnvironment(fn () => 'local');
        $this->get('/reader/login')->assertOk();
        $this->get('http://example.com/reader/login')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get('/reader/login')->assertForbidden();
    }

    public function test_non_test_web_requests_reject_missing_csrf_on_both_forms(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        foreach (['login', 'logout'] as $path) {
            $this->post(self::BASE.'/reader/'.$path)->assertStatus(419);
        }
    }
}
