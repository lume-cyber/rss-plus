<?php

namespace App\Http\Middleware;

use App\Models\Reader;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReaderTransport
{
    // Run after trusted proxy resolution and before the web session starts.
    public function handle(Request $request, Closure $next): Response
    {
        if (!Reader::enabled()) {
            return $next($request);
        }

        $local = app()->environment('local') && config('rssplus.reader.allow_http')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->ip(), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['127.0.0.1', 'localhost', '[::1]'], true)
            && !$request->headers->has('X-Forwarded-For') && !$request->headers->has('Forwarded');

        if (!$request->isSecure() && !$local && ($request->is('reader', 'reader/*') ||
            (!config('rssplus.reader.public') && $request->is('storage/*')))) {
            return response('Reader access requires HTTPS.', 403, ['Cache-Control' => 'no-store']);
        }
        if ($request->isSecure() || $local) {
            $request->attributes->set('reader.transport', true);
            config(['session.secure' => $request->isSecure(), 'session.http_only' => true,
                'session.same_site' => 'lax', 'session.domain' => null]);
        }
        return $next($request);
    }
}
