<?php

use App\Http\Middleware\RequireEdition;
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
        $middleware->alias(['panel.edition' => RequireEdition::class]);
        // Guests go to the panel login; logged in users on the login page go to the panel home.
        $middleware->redirectGuestsTo(fn () => route('panel.login'));
        $middleware->redirectUsersTo(fn () => route('panel.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Too many or too large photos in one go. PHP drops the whole request before the session
        // starts, so the panel gets its own page instead of a redirect with a message; the visual
        // editor, which asks for JSON, gets the message as JSON.
        $exceptions->render(fn (PostTooLargeException $exception, Request $request) => match (true) {
            ! $request->is('panel/*') => null,
            $request->expectsJson() => response()->json(['message' => 'Dit is te groot om te versturen. Kies een kleinere foto.'], 413),
            default => response()->view('panel.system.too-large', [], 413),
        });
    })->create();
