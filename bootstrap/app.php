<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Auth\AuthenticationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // L6 : middleware web standard (CSRF active sur les formulaires du dashboard).
        $middleware->web([
            \App\Http\Middleware\L6SecurityHeaders::class,
        ]);

        // Alias pour l'authentification du dashboard.
        $middleware->alias([
            'l6.auth' => \App\Http\Middleware\L6Authenticate::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'non_authentifie'], 401);
            }
            return redirect()->guest(route('l6.login'));
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'ressource_introuvable'], 404);
            }
            abort(404);
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'erreur_http', 'status' => $e->getStatusCode()], $e->getStatusCode());
            }
            return null; // laisser Laravel rendre la page d'erreur standard.
        });
    })
    ->create();
