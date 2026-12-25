<?php

namespace Tests\Feature;

use App\Rss\FeedFetchException;
use App\Rss\Http\DnsResolver;
use App\Rss\Http\DownloadBuffer;
use App\Rss\Http\PublicHttpClient;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PublicHttpClientTest extends TestCase
{
    public static function blockedUrls(): iterable
    {
        foreach ([
            '0.1.2.3', '10.0.0.1', '127.0.0.1', '100.64.0.1', '169.254.169.254',
            '172.31.255.255', '192.168.1.1', '192.0.0.9', '192.0.2.4', '192.88.99.1',
            '198.18.2.1', '198.51.100.1', '203.0.113.1', '239.255.255.1', '255.255.255.255',
            '[::]', '[::1]', '[::ffff:127.0.0.1]', '[::ffff:8.8.8.8]', '[fe90::1]',
            '[fc12::1]', '[fdaa::1]', '[ff02::1]', '[64:ff9b::1]', '[2001:db8::1]',
            '[2001::1]', '[2002::1]', '[3fff::1]', '[fe80::1%25eth0]',
            'localhost', 'foo.local', '127.1', '2130706433', '0x7f000001', '0177.0.0.1',
            'user:secret@example.com', 'example.com:0', 'example.com:99999',
            'example.com\\@example.com', 'example.com%2f', 'example.com:080',
        ] as $host) {
            yield $host => ["http://$host/feed"];
        }
        yield ['file:///tmp/feed'];
        yield ['ftp://example.com/rss'];
        yield ['//example.com/rss'];
        yield ["https://example.com/a\nb"];
        yield ['https://example.com/%zz'];
    }

    #[DataProvider('blockedUrls')]
    public function test_rejects_unsafe_urls_before_transport(string $url): void
    {
        Http::fake();
        $this->assertFailure($url, 'blocked');
        Http::assertNothingSent();
    }

    public function test_mixed_or_missing_dns_answers_never_reach_transport(): void
    {
        $this->mock(DnsResolver::class)->shouldReceive('addresses')->twice()
            ->andReturn(['93.184.216.34', 'fd00::1'], []);
        Http::fake();
        $this->assertFailure('https://example.com/a', 'blocked');
        $this->assertFailure('https://example.com/b', 'network');
        Http::assertNothingSent();
    }

    public function test_rebinding_on_relative_redirect_is_blocked_after_one_pinned_request(): void
    {
        $this->mock(DnsResolver::class)->shouldReceive('addresses')->with('example.com')
            ->twice()->andReturn(['93.184.216.34'], ['127.0.0.1']);
        Http::fake(function ($request, $options) {
            $this->assertSame('https://example.com:8443/start', $request->url());
            $this->assertSame(['::93.184.216.34:'], $options['curl'][CURLOPT_CONNECT_TO]);
            $this->assertTrue($options['verify']);
            $this->assertTrue($options['curl'][CURLOPT_FRESH_CONNECT]);
            $this->assertFalse($options['allow_redirects']);
            $this->assertSame('', $options['proxy']);
            $this->assertLessThanOrEqual(5, $options['connect_timeout']);
            $this->assertLessThanOrEqual(10, $options['timeout']);
            return Http::response('', 302, ['Location' => '/next']);
        });
        $this->assertFailure('https://example.com:8443/start', 'blocked');
        Http::assertSentCount(1);
    }

    public function test_public_redirects_are_independently_pinned_including_ipv6(): void
    {
        $this->mock(DnsResolver::class)->shouldReceive('addresses')->once()
            ->with('news.example.com')->andReturn(['2606:4700:4700::1111']);
        $pins = [];
        Http::fake(function ($request, $options) use (&$pins) {
            $pins[] = $options['curl'][CURLOPT_CONNECT_TO][0];
            return match ($request->url()) {
                'http://1.1.1.1/rss' => Http::response('', 301, ['Location' => 'https://news.example.com/path/feed']),
                'https://news.example.com/path/feed' => Http::response('', 307, ['Location' => '//[2606:4700:4700::1001]/next']),
                'https://[2606:4700:4700::1001]/next' => Http::response('ok'),
            };
        });
        $this->assertSame('ok', app(PublicHttpClient::class)->get('http://1.1.1.1/rss', 10)->body());
        $this->assertSame(['::1.1.1.1:', '::[2606:4700:4700::1111]:', '::[2606:4700:4700::1001]:'], $pins);
    }

    public function test_blocked_redirects_and_redirect_limit(): void
    {
        Http::fakeSequence()
            ->push('', 303, ['Location' => '//169.254.169.254/'])
            ->push('', 308, ['Location' => 'http://example.com/downgrade'])
            ->push('', 302, ['Location' => 'file:///tmp/feed'])
            ->push('', 302, ['Location' => 'https://user:token@example.com/feed'])
            ->push('', 302)
            ->push('', 302, ['Location' => '/loop'])
            ->push('', 302, ['Location' => '/loop'])
            ->push('', 302, ['Location' => '/loop'])
            ->push('', 302, ['Location' => '/loop']);
        for ($i = 0; $i < 6; $i++) {
            $this->assertFailure('https://example.com/rss', 'blocked');
        }
        Http::assertSentCount(9);
    }

    public function test_budget_includes_redirect_bodies_and_stops_writes_before_overflow(): void
    {
        Http::fakeSequence()->push('12345678', 302, ['Location' => '/next'])->push('abc');
        $this->assertFailure('https://example.com/rss', 'too_large');
        $sink = new DownloadBuffer(Utils::streamFor(), 4);
        $this->assertSame(4, $sink->write('1234'));
        try {
            $sink->write('5');
            $this->fail('Expected oversized chunk rejection');
        } catch (FeedFetchException $e) {
            $this->assertSame('too_large', $e->reason);
            $this->assertSame(4, $sink->getSize());
            $this->assertTrue($sink->overflow);
        }
    }

    public function test_transport_errors_do_not_leak_sensitive_urls(): void
    {
        Http::fake(fn () => throw new ConnectionException('https://example.com/?token=secret'));
        $this->assertFailure('https://example.com/?token=secret', 'network');
    }

    private function assertFailure(string $url, string $reason): void
    {
        try {
            app(PublicHttpClient::class)->get($url, 10);
            $this->fail('Expected request rejection');
        } catch (FeedFetchException $e) {
            $this->assertSame($reason, $e->reason);
            $this->assertStringNotContainsString('secret', $e->getMessage());
            $this->assertStringNotContainsString('example.com', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }
}
