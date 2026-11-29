<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** En-tetes de securite de base (dashboard et pages publiques L6). */
class L6SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        return $response;
    }
}
