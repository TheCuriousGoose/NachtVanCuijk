<?php

namespace App\Http\Middleware;

use App\Enums\StandardPage;
use App\Services\Content\PageService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePageIsVisible
{
    public function __construct(private readonly PageService $pages) {}

    public function handle(Request $request, Closure $next, string $page): Response
    {
        abort_unless($this->pages->isOnWebsite(StandardPage::from($page)), 404);

        return $next($request);
    }
}
