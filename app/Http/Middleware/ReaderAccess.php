<?php

namespace App\Http\Middleware;

use App\Http\ReaderSession;
use App\Models\Reader;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class ReaderAccess
{
    public function handle(Request $request, Closure $next, string $mode): Response
    {
        $public = config('rssplus.reader.public');
        if ($mode === 'public' || $mode === 'status') {
            if ($public) {
                return $next($request);
            }
            if ($mode === 'status' || $request->expectsJson()) {
                return response('', 404, ['Cache-Control' => 'no-store']);
            }
            return redirect('reader/login')->header('Cache-Control', 'no-store');
        }
        if ($public && $mode === 'thumbnail') {
            return $next($request);
        }
        abort_unless(Reader::enabled(), 404);
        abort_unless($request->attributes->get('reader.transport'), 403);

        $reader = ReaderSession::guard()->user();
        abort_if($reader !== null && !$reader instanceof Reader, 403);
        $session = $request->session();
        $now = now()->timestamp;
        if ($reader instanceof Reader && ($reader->disabled_at !== null ||
            $reader->auth_version !== $session->get('reader.version') ||
            $now - $session->get('reader.active', 0) >= 60 * config('session.lifetime'))) {
            ReaderSession::invalidate($request);
            $reader = null;
        }

        if (!$reader && $mode !== 'login') {
            if ($mode === 'thumbnail' || $mode === 'poll' || $request->expectsJson()) {
                return response('', $mode === 'thumbnail' ? 404 : 401, ['Cache-Control' => 'no-store']);
            }
            $response = $request->header('X-Inertia')
                ? Inertia::location(url('reader/login')) : redirect('reader/login');
        } elseif ($reader && $mode === 'login') {
            $response = redirect('reader');
        } else {
            if ($reader && $mode === 'workspace') {
                $session->put('reader.active', $now);
            }
            Inertia::disableSsr();
            Inertia::encryptHistory();
            $response = $next($request);
        }

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Frame-Options', 'DENY');
        return $response;
    }
}
