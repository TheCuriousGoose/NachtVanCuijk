<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Page;
use App\Services\Content\PageDraftService;
use App\Services\Content\PageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PageCopyController extends Controller
{
    public function __invoke(Request $request, PageService $pages, PageDraftService $drafts, Event $event, string $page): RedirectResponse
    {
        $page = $pages->findOrFail($page);
        abort_unless($page instanceof Page, 404);

        $userId = $request->user()->getKey();
        $copy = $pages->duplicate($page, $userId);
        $drafts->copyToDraft($event, $page, $copy, $userId);

        return to_route('panel.pages.index', $event)->with('success', "{$copy->label()} is gemaakt. Hij staat nog niet op de website.");
    }
}
