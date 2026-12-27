<?php

namespace App\Http;

use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class ReaderSession
{
    public static function guard(): SessionGuard
    {
        $guard = Auth::guard('reader');
        if (!$guard instanceof SessionGuard) {
            throw new \LogicException('Reader authentication requires a session guard.');
        }

        return $guard;
    }

    public static function invalidate(Request $request): void
    {
        self::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put('reader.signed_out', true);
    }
}
