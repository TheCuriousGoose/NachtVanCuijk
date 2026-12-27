<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Page;
use App\Services\Content\PageLinkFinder;
use App\Services\Content\PageService;
use App\Services\Events\CurrentEventService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PageTrashController extends Controller
{
    public function store(Request $request, PageService $pages, PageLinkFinder $links, CurrentEventService $currentEvent, Event $event, string $page): RedirectResponse
    {
        $page = $pages->findOrFail($page);
        abort_unless($page instanceof Page, 404);
        $pages->trash($page, $request->user()->getKey());

        return to_route('panel.pages.index', $event)
            ->with('success', "{$page->label()} staat in de prullenbak.")
            ->with('warning', $links->warningFor($page, $event, $currentEvent->active()));
    }

    public function restore(Request $request, PageService $pages, Event $event, string $page): RedirectResponse
    {
        $page = $this->inTrash($pages, $page);
        $old = $page->restore_slug;
        $slug = $pages->restore($page, $request->user()->getKey());

        return to_route('panel.pages.index', $event)->with('success', $slug === $old
            ? "{$page->label()} is teruggezet."
            : "{$page->label()} is teruggezet op /{$slug}, omdat /{$old} intussen van een andere pagina is.");
    }

    public function destroy(PageService $pages, Event $event, string $page): RedirectResponse
    {
        $page = $this->inTrash($pages, $page);
        $pages->delete($page);

        return to_route('panel.pages.index', [$event, 'filter' => 'trash'])->with('success', "{$page->label()} is voorgoed verwijderd.");
    }

    private function inTrash(PageService $pages, string $key): Page
    {
        return $pages->trashed()->first(fn (Page $page) => $page->key() === $key) ?? abort(404);
    }
}
