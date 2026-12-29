<?php

namespace App\Http\Controllers;

use App\Http\ReaderSession;
use App\Models\Reader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class ReaderSessionController
{
    public function show(Request $request, ?string $error = null, int $status = 200): Response
    {
        Inertia::clearHistory();
        return Inertia::render('ReaderLogin', [
            'csrf' => $request->session()->token(),
            'publicReader' => config('rssplus.reader.public'),
            'error' => $error,
            'signedOut' => $request->session()->pull('reader.signed_out', false),
        ])->toResponse($request)->setStatusCode($status);
    }

    public function login(Request $request): Response
    {
        $username = $request->post('username');
        $username = is_string($username) ? strtolower(trim($username)) : '';
        $password = $request->post('password');
        $source = 'reader:ip:'.hash('sha256', (string) $request->ip());
        $attempt = 'reader:login:'.hash('sha256', $source.'|'.$username);
        if (RateLimiter::tooManyAttempts($source, 15) || RateLimiter::tooManyAttempts($attempt, 5)) {
            $response = $this->show($request, 'Too many attempts. Try again in a minute.', 429);
            $response->headers->set('Retry-After', '60');
            return $response;
        }

        // Fetch the sole profile regardless of the submitted username.
        $reader = Reader::query()->find(1);
        if (!$reader || !is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
            || !Hash::check($password, $reader->password_hash) || !hash_equals($reader->username, $username)
            || $reader->disabled_at !== null) {
            RateLimiter::hit($source, 60);
            RateLimiter::hit($attempt, 60);
            return $this->show($request, 'Unable to sign in. Check your username and password.', 422);
        }

        RateLimiter::clear($attempt);
        ReaderSession::guard()->login($reader);
        $request->session()->put(['reader.version' => $reader->auth_version, 'reader.active' => now()->timestamp]);
        Inertia::clearHistory();
        return redirect('reader', 303);
    }

    public function logout(Request $request): Response
    {
        ReaderSession::invalidate($request);
        Inertia::clearHistory();
        return redirect('reader/login', 303);
    }
}
