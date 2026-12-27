<?php

namespace App\Http\Controllers\Panel\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\StorePageRequest;
use App\Http\Requests\Panel\Content\UpdatePageRequest;
use App\Models\Event;
use App\Models\Page;
use App\Services\Content\PageDraftService;
use App\Services\Content\PageLinkFinder;
use App\Services\Content\PageListQuery;
use App\Services\Content\PageRenderer;
use App\Services\Content\PageService;
use App\Services\Events\CurrentEventService;
use App\Services\Settings\SiteMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(private readonly PageService $pages) {}

    public function current(CurrentEventService $currentEvent): RedirectResponse
    {
        return to_route('panel.pages.index', $currentEvent->forPanel());
    }

    public function index(Request $request, PageListQuery $list, CurrentEventService $currentEvent, Event $event): View
    {
        // Both may come as a list in a made up address.
        $text = fn (string $name) => is_string($request->query($name)) ? $request->query($name) : '';
        $filter = isset(PageListQuery::FILTERS[$text('filter')]) ? $text('filter') : 'all';
        $search = mb_substr($text('q'), 0, 100);
        $all = $list->rows($event);

        return view('panel.content.pages.index', [
            'event' => $event,
            'chosen' => $currentEvent->forPanel()?->is($event) ? null : $currentEvent->forPanel(),
            'filter' => $filter,
            'search' => $search,
            'searchable' => $all->count() > 10 || $search !== '',
            'trashed' => $filter === 'trash' ? $list->trash() : [],
        ] + $list->filter($all, $filter, $search));
    }

    public function create(Event $event, SiteMenu $menu): View
    {
        return view('panel.content.pages.create', [
            'event' => $event,
            'copies' => $this->pages->customPages()->mapWithKeys(fn (Page $page) => [$page->key() => 'Kopie van '.$page->label()]),
            'menuFull' => $menu->isFull(null),
            'footerFull' => $menu->columns()->every(fn ($column) => $menu->isFull($column)),
        ]);
    }

    public function store(StorePageRequest $request, PageDraftService $drafts, SiteMenu $menu, Event $event): RedirectResponse
    {
        $data = $request->validated();
        $page = $this->pages->create($data['title'], $data['slug'] ?? null, $request->user()->getKey());

        if (filled($data['start'] ?? null)) {
            $drafts->copyToDraft($event, $this->pages->findOrFail($data['start']), $page, $request->user()->getKey());
        }

        $label = Str::limit($page->label(), 30, '');
        $link = 'page:'.$page->key();

        if ($request->boolean('menu') && ! $menu->isFull(null)) {
            $menu->add($label, $link, null);
        }

        $column = $menu->columns()->first(fn ($column) => ! $menu->isFull($column));

        if ($request->boolean('footer') && $column !== null) {
            $menu->add($label, $link, $column);
        }

        return to_route('panel.editor.show', [$event, $page->key()]);
    }

    public function edit(Event $event, string $page): View
    {
        $page = $this->pages->findOrFail($page);
        $record = $this->pages->record($page);

        return view('panel.content.pages.settings', [
            'event' => $event,
            'key' => $page->key(),
            'label' => $this->pages->label($page),
            'path' => $page->path(),
            'standard' => ! $page instanceof Page,
            'slug' => $page instanceof Page ? $record->getAttributeValue('slug') : null,
            'description' => $record->description,
            'fallback' => $record->description === null ? $this->pages->description($page, $event) : null,
            'canHide' => $this->pages->canHide($page),
            'hidden' => $this->pages->isHidden($page, $event),
        ]);
    }

    public function update(UpdatePageRequest $request, PageLinkFinder $links, CurrentEventService $currentEvent, Event $event, string $page): RedirectResponse
    {
        $page = $this->pages->findOrFail($page);
        $data = $request->validated();
        $this->pages->update($page, [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'slug' => $data['slug'] ?? null,
        ], $request->user()->getKey());

        $hides = $this->pages->canHide($page) && ! $request->boolean('visible') && ! $this->pages->isHidden($page, $event);

        if ($this->pages->canHide($page)) {
            $this->pages->setHidden($event, $page, ! $request->boolean('visible'));
        }

        return to_route('panel.pages.index', $event)
            ->with('success', "De instellingen van {$data['title']} zijn opgeslagen.")
            ->with('warning', $hides ? $links->warningFor($page, $event, $currentEvent->active()) : null);
    }

    public function preview(Request $request, PageRenderer $view, PageDraftService $drafts, Event $event, string $page = 'home'): Response
    {
        $page = $this->pages->findOrFail($page);
        $draft = $request->boolean('draft') && $drafts->hasDraft($event, $page)
            ? $drafts->current($event, $page)->where('is_visible', true)->values()->toBase()
            : null;

        return response($view->view($page, $event, preview: true, blocks: $draft))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }
}
