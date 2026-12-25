<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RssPlusAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('rssplus.admin.enabled'), 404);
        abort_unless($request->isSecure() || config("rssplus.admin.allow_http"), 403, "Administration requires HTTPS.");

        $username = (string) config('rssplus.admin.username');
        $hash = (string) config('rssplus.admin.password_hash');

        abort_if($hash === '', 503, 'Administration is not configured.');

        $valid = hash_equals($username, (string) $request->getUser())
            && password_verify((string) $request->getPassword(), $hash);

        if (!$valid) {
            return response('Authentication required.', 401, [
                'WWW-Authenticate' => 'Basic realm="RSS+ Administration"',
                'Cache-Control' => 'no-store',
            ]);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
