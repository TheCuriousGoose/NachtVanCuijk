<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageRedirect;
use App\Services\Content\EventPage;
use App\Services\Content\PageService;
use App\Services\Editions\CurrentEdition;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomPageController extends Controller
{
    public function __invoke(Request $request, EventPage $view, PageService $pages, CurrentEdition $editions, string $slug): View|RedirectResponse
    {
        $event = $editions->active();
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
