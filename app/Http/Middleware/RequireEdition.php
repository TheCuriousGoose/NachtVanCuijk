<?php

namespace App\Http\Middleware;

use App\Services\Editions\CurrentEdition;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For panel pages that need an edition: without any, the organiser is sent to make one. */
class RequireEdition
{
    public function __construct(private readonly CurrentEdition $editions) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->editions->forPanel() === null) {
            return to_route('panel.events.index')->with('error', 'Maak eerst een editie. Daarna kun je de pagina\'s aanpassen.');
        }

        return $next($request);
    }
}
