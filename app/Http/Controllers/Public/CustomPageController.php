<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRedirect;
use App\Services\Content\PageRenderer;
use App\Services\Content\PageService;
use App\Services\Events\CurrentEventService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomPageController extends Controller
{
    public function __invoke(Request $request, PageRenderer $view, PageService $pages, CurrentEventService $currentEvent, string $slug): View|RedirectResponse
    {
        $event = $currentEvent->active();
        $page = $pages->findByPath($slug);

        if ($page instanceof Page) {
            abort_unless($pages->isAvailable($page, $event), 404);

            return $view->view($page, $event);
        }

        $moved = PageRedirect::query()->with('page')->where('old_slug', $slug)->first()?->page;
        abort_unless($moved instanceof Page && $pages->isAvailable($moved, $event), 404);

        $query = (string) $request->server('QUERY_STRING');

        return redirect($moved->path().($query === '' ? '' : '?'.$query), 301);
    }
}
