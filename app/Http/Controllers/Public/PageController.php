<?php

namespace App\Http\Controllers\Public;

use App\Enums\StandardPage;
use App\Http\Controllers\Controller;
use App\Services\Content\PageRenderer;
use App\Services\Content\PageService;
use App\Services\Events\CurrentEventService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function __invoke(Request $request, PageRenderer $view, PageService $pages, CurrentEventService $currentEvent, string $page): View|RedirectResponse
    {
        // "/index.php" reaches the home route with the script name as base url.
        if ($page === StandardPage::Home->value && str_ends_with($request->getBaseUrl(), '/index.php')) {
            $directory = substr($request->getBaseUrl(), 0, -strlen('index.php'));

            $query = (string) $request->server('QUERY_STRING');

            return redirect()->away($request->getSchemeAndHttpHost().$directory.($query === '' ? '' : '?'.$query), 301);
        }

        $page = StandardPage::from($page);
        abort_unless($pages->isOnWebsite($page), 404);

        return $view->view($page, $currentEvent->active());
    }
}
