<?php

namespace Tests;

use App\Rss\Http\DnsResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->app->instance(DnsResolver::class, new class extends DnsResolver {
            public function addresses(string $host): array
            {
                return $host === 'example.com' ? ['93.184.216.34'] : [];
            }
        });
    }
}
