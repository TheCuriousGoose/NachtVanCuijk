<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Content\PageLinkFinder;
use App\Services\Content\PageService;
use App\Services\Events\CurrentEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PageVisibilityController extends Controller
{
    public function __invoke(Request $request, PageService $pages, PageLinkFinder $links, CurrentEventService $currentEvent, Event $event, string $page): RedirectResponse
    {
        $page = $pages->findOrFail($page);
        abort_unless($pages->canHide($page), 404);

        $visible = $request->boolean('visible');
        $pages->setHidden($event, $page, ! $visible);
        $label = $pages->label($page);

        return to_route('panel.pages.index', $event)
            ->with('success', $visible ? "{$label} wordt weer getoond." : "{$label} is verborgen voor deze editie.")
            ->with('warning', $visible ? null : $links->warningFor($page, $event, $currentEvent->active()));
    }
}
