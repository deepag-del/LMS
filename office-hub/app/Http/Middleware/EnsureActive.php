<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Signs out anyone whose account was disabled after they logged in. */
class EnsureActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->active) {
            if ($request->expectsJson()) {
                $request->user()->currentAccessToken()?->delete();

                return response()->json(['message' => 'This sign-in has been disabled.'], 401);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'This sign-in has been disabled.']);
        }

        return $next($request);
    }
}
