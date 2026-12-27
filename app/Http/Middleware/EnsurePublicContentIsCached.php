<?php

namespace App\Http\Middleware;

use App\Services\Cache\PublicContentCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePublicContentIsCached
{
    public function __construct(private readonly PublicContentCache $content) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->content->enable();

        try {
            return $next($request);
        } finally {
            $this->content->disable();
        }
    }
}
