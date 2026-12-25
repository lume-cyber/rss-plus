<?php

namespace Tests\Feature;

use App\Http\Middleware\RssPlusAdmin;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class RssPlusAdminTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'rssplus.admin.enabled' => true,
            'rssplus.admin.username' => 'admin',
            'rssplus.admin.password_hash' => password_hash(
                'test-password',
                PASSWORD_DEFAULT
            ),
            'rssplus.admin.allow_http' => false,
        ]);
    }

    public function test_disabled_administration_is_rejected(): void
    {
        config(['rssplus.admin.enabled' => false]);

        $this->expectException(HttpException::class);

        (new RssPlusAdmin())->handle(
            Request::create('https://localhost/admin'),
            fn () => response('OK')
        );
    }

    public function test_http_is_rejected_by_default(): void
    {
        $this->expectException(HttpException::class);

        (new RssPlusAdmin())->handle(
            Request::create('http://localhost/admin'),
            fn () => response('OK')
        );
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = (new RssPlusAdmin())->handle(
            Request::create('https://localhost/admin'),
            fn () => response('OK')
        );

        $this->assertSame(401, $response->getStatusCode());
    }

    public function test_valid_credentials_are_accepted(): void
    {
        $request = Request::create(
            'https://localhost/admin',
            'GET',
            [],
            [],
            [],
            [
                'PHP_AUTH_USER' => 'admin',
                'PHP_AUTH_PW' => 'test-password',
            ]
        );

        $response = (new RssPlusAdmin())->handle(
            $request,
            fn () => response('OK')
        );

        $this->assertSame(200, $response->getStatusCode());
    }
}
