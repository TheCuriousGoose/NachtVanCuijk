<?php

use App\Http\Middleware\EnsureCanonicalHost;
use App\Http\Middleware\EnsureEventExists;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::prefix('panel')
                ->name('panel.')
                ->middleware('web')
                ->group(base_path('routes/panel.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustHosts(at: fn () => EnsureCanonicalHost::trustedHosts(), subdomains: false);
        $middleware->append(EnsureCanonicalHost::class);

        $middleware->alias(['panel.event' => EnsureEventExists::class]);
        $middleware->redirectGuestsTo(fn () => route('panel.login'));
        $middleware->redirectUsersTo(fn () => route('panel.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // PHP drops a too large request before the session starts, so no redirect with a message.
        $exceptions->render(fn (PostTooLargeException $exception, Request $request) => match (true) {
            ! $request->is('panel/*') => null,
            $request->expectsJson() => response()->json(['message' => 'Dit is te groot om te versturen. Kies een kleinere foto.'], 413),
            default => response()->view('panel.system.too-large', [], 413),
        });
    })->create();
