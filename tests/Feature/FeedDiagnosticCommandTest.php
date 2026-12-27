<?php

namespace Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class FeedDiagnosticCommandTest extends TestCase
{
    private const URL = 'https://example.com/rss';

    public function test_valid_empty_feed(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'example.com/*' => Http::response(
                '<rss version="2.0"><channel/></rss>'
            ),
        ]);

        $this->artisan('rss:test-feed', ['url' => self::URL])
            ->expectsOutput('Valid feed. Found 0 usable articles.')
            ->assertExitCode(0);
    }

    public function test_http_failure(): void
    {
        Http::preventStrayRequests();

        Http::fake([
            'example.com/*' => Http::response('', 404),
        ]);

        $this->artisan('rss:test-feed', ['url' => self::URL])
            ->expectsOutput('[http] Feed returned HTTP 404')
            ->assertExitCode(1);
    }

    public function test_connection_failure(): void
    {
        Http::preventStrayRequests();

        Http::fake(fn () => throw new ConnectionException(
            'Simulated connection timeout'
        ));

        $this->artisan('rss:test-feed', ['url' => self::URL])
            ->expectsOutput(
                '[network] Feed connection failed or timed out.'
            )
            ->assertExitCode(1);
    }
}
