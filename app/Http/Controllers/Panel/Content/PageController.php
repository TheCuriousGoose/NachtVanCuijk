<?php

namespace App\Http\Controllers\Panel\Content;

use App\Enums\BlockPage;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Content\EventPage;
use App\Services\Content\PageDrafts;
use App\Services\Editions\CurrentEdition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The pages of the website of one edition: the list and the preview. */
class PageController extends Controller
{
    /** "Pagina's" in the menu: those of the edition the organiser works in. */
    public function current(CurrentEdition $editions): RedirectResponse
    {
        return to_route('panel.pages.index', $editions->forPanel());
    }

    public function index(PageDrafts $drafts, Event $event): View
    {
        return view('panel.content.pages.index', [
            'event' => $event,
            'pages' => BlockPage::cases(),
            'drafts' => $drafts->pagesWithDraft($event),
        ]);
    }

    /**
     * The page as visitors would see it, also for an edition that is not active. With "draft" the
     * unpublished changes of the visual editor are shown.
     */
    public function preview(Request $request, EventPage $pages, PageDrafts $drafts, Event $event, BlockPage $page = BlockPage::Home): Response
    {
        $draft = $request->boolean('draft') && $drafts->hasDraft($event, $page)
            ? $drafts->current($event, $page)->where('is_visible', true)->values()->toBase()
            : null;

        return response($pages->view($page, $event, preview: true, blocks: $draft))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
