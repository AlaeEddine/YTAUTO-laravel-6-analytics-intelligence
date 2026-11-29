<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Authentification session du dashboard L6 (guard l6-web). */
class L6Authenticate
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard('l6-web')->check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['error' => 'non_authentifie'], 401);
        }

        return redirect()->guest(route('l6.login'));
    }
}
