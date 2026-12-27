<?php

namespace App\Http\Controllers\Panel;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\EventPage;
use App\Services\PageBlocks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The pages of the website of one edition: their blocks in order, and the preview. */
class PageController extends Controller
{
    /** "Pagina's" in the menu: those of the active edition, else of the latest one. */
    public function current(): RedirectResponse
    {
        $event = Event::currentOrLatest();

        return $event
            ? to_route('panel.pages.index', $event)
            : to_route('panel.events.index')->with('error', 'Maak eerst een editie. Daarna kun je de pagina\'s aanpassen.');
    }

    public function index(PageBlocks $pages, Event $event, BlockPage $page = BlockPage::Home): View
    {
        return view('panel.pages.index', [
            'event' => $event,
            'page' => $page,
            'blocks' => $event->blocks()->with('items')->forPage($page)->ordered()->get(),
            'types' => array_filter(BlockType::cases(), fn (BlockType $type) => $pages->canAdd($event, $page, $type)),
        ]);
    }

    public function store(Request $request, PageBlocks $pages, Event $event, BlockPage $page): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', Rule::enum(BlockType::class)]]);
        $block = $pages->add($event, $page, BlockType::from($data['type']));

        if ($block === null) {
            return to_route('panel.pages.index', [$event, $page->value])->with('error', 'Dit blok kan niet (nog een keer) op deze pagina.');
        }

        return to_route('panel.blocks.edit', [$event, $block])
            ->with('success', 'Het blok is toegevoegd. Vul het hieronder in; een leeg blok is op de website niet te zien.');
    }

    /** The page as visitors would see it, also for an edition that is not active. */
    public function preview(EventPage $pages, Event $event, BlockPage $page = BlockPage::Home): Response
    {
        return response($pages->view($page, $event, preview: true))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
