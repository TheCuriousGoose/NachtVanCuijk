<?php

namespace App\Providers;

use App\Http\Middleware\EnsureSeparatePanelSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class PanelServiceProvider extends ServiceProvider
{
    private const EXPIRED = 'Je was uitgelogd. Wat je net verstuurde is niet opgeslagen. Log opnieuw in.';

    public function boot(): void
    {
        // Global, so it runs before the session starts.
        $this->app->make(Kernel::class)->pushMiddleware(EnsureSeparatePanelSession::class);

        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler): void {
            if (! $handler instanceof Handler) {
                return;
            }

            $this->reportQueriesWithoutData($handler);
            $this->sayThatNothingWasSaved($handler);
        });
    }

    /** The message of a query error, and the driver's own, hold names and addresses. */
    private function reportQueriesWithoutData(Handler $handler): void
    {
        $handler->reportable(function (Throwable $exception): bool {
            // A view wraps a query error and repeats its message.
            for ($cause = $exception; $cause !== null && ! $cause instanceof QueryException; $cause = $cause->getPrevious()) {
            }

            if ($cause === null) {
                return true;
            }

            $app = base_path('app');

            Log::error('Database query failed.', [
                'type' => $cause::class,
                'sqlstate' => (string) $cause->getCode(),
                'driver_code' => $cause->errorInfo[1] ?? null,
                'connection' => $cause->getConnectionName(),
                'sql' => $cause->getSql(),
                'at' => collect($cause->getTrace())
                    ->filter(fn (array $frame) => str_starts_with($frame['file'] ?? '', $app))
                    ->map(fn (array $frame) => substr($frame['file'], strlen($app) + 1).':'.($frame['line'] ?? 0))
                    ->take(8)->values()->all(),
            ]);

            // False skips the default log entry, which has the values.
            return false;
        });
    }

    private function sayThatNothingWasSaved(Handler $handler): void
    {
        $handler->renderable(fn (HttpException $exception, Request $request) => $exception->getStatusCode() === 419
            ? $this->toLogin($request)
            : null);

        $handler->renderable(fn (AuthenticationException $exception, Request $request) => $request->isMethodSafe()
            ? null
            : $this->toLogin($request));
    }

    private function toLogin(Request $request): ?RedirectResponse
    {
        if (! $request->is('panel', 'panel/*') || $request->expectsJson()) {
            return null;
        }

        if (auth()->check()) {
            return back()->with('error', 'Het formulier was verlopen. Probeer het opnieuw.');
        }

        if ($request->routeIs('panel.login')) {
            return to_route('panel.login')->with('expired', 'De pagina was verlopen. Log opnieuw in.');
        }

        return redirect()->guest(route('panel.login'))->with('expired', self::EXPIRED);
    }
}
