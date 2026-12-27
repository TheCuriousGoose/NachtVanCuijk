<?php

namespace App\Http\Controllers\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\Content\EventPage;
use App\Services\Content\PageBlocks;
use App\Services\Content\PageDrafts;
use App\Services\Editions\CurrentEdition;
use App\Support\Content\FixedBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The pages of the website of one edition: their blocks in order, and the preview. */
class PageController extends Controller
{
    /** "Pagina's" in the menu: those of the edition the organiser works in. */
    public function current(CurrentEdition $editions): RedirectResponse
    {
        return to_route('panel.pages.index', $editions->forPanel());
    }

    public function index(PageBlocks $pages, PageDrafts $drafts, FixedBlocks $fixed, Event $event, BlockPage $page = BlockPage::Home): View
    {
        $pages->ensure($event, $page);

        return view('panel.content.pages.index', [
            'event' => $event,
            'page' => $page,
            'hasDraft' => $drafts->hasDraft($event, $page),
            'blocks' => $event->pageBlocks($page)->get(),
            'fixed' => $fixed,
            'types' => array_filter(BlockType::cases(), fn (BlockType $type) => $pages->canAdd($event, $page, $type)),
        ]);
    }

    public function store(Request $request, PageBlocks $pages, Event $event, BlockPage $page): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::enum(BlockType::class)]]);
        // Else the first block added to an empty page would take the place of the standard content.
        $pages->ensure($event, $page);
        $block = $pages->add($event, $page, BlockType::from($data['type']));

        if ($block === null) {
            return to_route('panel.pages.index', [$event, $page->value])->with('error', 'Dit blok kan niet (nog een keer) op deze pagina.');
        }

        return to_route('panel.blocks.edit', [$event, $block])
            ->with('success', 'Het blok is toegevoegd. Vul het hieronder in; een leeg blok is op de website niet te zien.');
    }

    /**
     * The page as visitors would see it, also for an edition that is not active. With "concept" the
     * unpublished changes of the visual editor are shown.
     */
    public function preview(Request $request, EventPage $pages, PageDrafts $drafts, Event $event, BlockPage $page = BlockPage::Home): Response
    {
        $draft = $request->boolean('concept') && $drafts->hasDraft($event, $page)
            ? $drafts->current($event, $page)->where('is_visible', true)->values()->toBase()
            : null;

        return response($pages->view($page, $event, preview: true, blocks: $draft))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
