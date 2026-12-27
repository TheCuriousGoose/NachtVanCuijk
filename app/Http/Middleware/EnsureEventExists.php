<?php

namespace App\Http\Middleware;

use App\Services\Events\CurrentEventService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEventExists
{
    public function __construct(private readonly CurrentEventService $currentEvent) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->currentEvent->forPanel() === null) {
            return to_route('panel.events.index')->with('error', 'Maak eerst een editie. Daarna kun je de pagina\'s aanpassen.');
        }

        return $next($request);
    }
}
