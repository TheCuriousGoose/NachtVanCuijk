<?php

namespace App\Services\Content;

use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventPageDraft;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\User;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use App\Support\Content\SitePage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PageListQuery
{
    public const array FILTERS = ['all' => 'Alles', 'live' => 'Op de website', 'drafts' => 'Concepten', 'hidden' => 'Verborgen', 'trash' => 'Prullenbak'];

    public function __construct(
        private readonly PageService $pages,
        private readonly PageDraftService $drafts,
        private readonly SiteMenu $menu,
        private readonly SiteSettings $settings,
        private readonly PageLinkFinder $links,
    ) {}

    /** @return Collection<int, array<string, mixed>> */
    public function rows(Event $event): Collection
    {
        $withDraft = $this->drafts->pagesWithDraft($event);
        $changes = $this->changes($event);
        $places = $this->menuPlaces();
        $warnings = $this->linkWarnings($event);

        return (new Collection($this->pages->all()))->map(function (SitePage $page) use ($event, $withDraft, $changes, $places, $warnings): array {
            $hidden = $this->pages->isHidden($page, $event);
            $draft = in_array($page->key(), $withDraft, true);
            $published = $page instanceof StandardPage || $this->pages->hasContent($page, $event);
            $live = (bool) $event->is_active && $this->pages->isAvailable($page, $event);
            $visit = $live && $page !== StandardPage::Confirmation;

            return [
                'page' => $page,
                'key' => $page->key(),
                'title' => $this->pages->label($page),
                'path' => $page->path(),
                'standard' => $page instanceof StandardPage,
                'canHide' => $this->pages->canHide($page),
                'hidden' => $hidden,
                'live' => $live,
                'draft' => $draft,
                'concept' => $draft || ! $published,
                'status' => match (true) {
                    $hidden => ['warning', 'Verborgen'],
                    $draft => ['warning', 'Concept: niet-gepubliceerde wijzigingen'],
                    $live => ['success', 'Op de website'],
                    default => ['neutral', 'Nog niet op de website'],
                },
                'menu' => $this->menuText($page, $places),
                'warnings' => $warnings[$page->key()] ?? [],
                'changed' => $changes[$page->key()] ?? null,
                'viewUrl' => $visit ? url($page->path()) : route('panel.pages.preview', [$event, $page->key()] + ($draft ? ['draft' => 1] : [])),
            ];
        });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{rows: Collection<int, array<string, mixed>>, counts: array<string, int>}
     */
    public function filter(Collection $rows, string $filter, string $search): array
    {
        $sets = [
            'all' => $rows,
            'live' => $rows->where('live', true),
            'drafts' => $rows->where('concept', true),
            'hidden' => $rows->where('hidden', true),
        ];
        $search = mb_strtolower(trim($search));
        $found = ($sets[$filter] ?? $rows)->filter(fn (array $row) => $search === ''
            || str_contains(mb_strtolower($row['title']), $search)
            || str_contains(mb_strtolower($row['path']), $search));

        return [
            'rows' => $found->values(),
            'counts' => array_map(fn (Collection $set) => $set->count(), $sets) + ['trash' => $this->pages->trashed()->count()],
        ];
    }

    /** @return list<array{page: Page, usage: array{blocks: int, photos: int, links: int}, by: ?string}> */
    public function trash(): array
    {
        $pages = $this->pages->trashed();
        $names = User::query()->whereKey($pages->pluck('updated_by')->filter()->all())->pluck('name', 'id');

        return $pages->map(fn (Page $page) => [
            'page' => $page,
            'usage' => $this->pages->usage($page),
            'by' => $names[$page->updated_by] ?? null,
        ])->all();
    }

    /** @return array<string, list<string>> */
    private function linkWarnings(Event $event): array
    {
        $warnings = [];

        foreach ($this->links->broken($event) as ['holder' => $holder, 'block' => $block, 'path' => $path, 'target' => $target]) {
            $warnings[$holder->key()][] = $block.' linkt naar '.($target === null ? $path : $this->pages->label($target)).': '.match (true) {
                $target === null => 'deze pagina bestaat niet',
                $target instanceof Page && $target->isTrashed() => 'deze pagina staat in de prullenbak',
                default => 'deze pagina staat niet op de website',
            };
        }

        return $warnings;
    }

    /** @return array<string, array{at: Carbon, by: ?string}> */
    private function changes(Event $event): array
    {
        $found = [];
        $note = function (string $key, ?Carbon $at, ?int $user) use (&$found): void {
            if ($at !== null && (! isset($found[$key]) || $at->greaterThan($found[$key]['at']))) {
                $found[$key] = ['at' => $at, 'user' => $user];
            }
        };

        foreach (EventPageDraft::query()->where('event_id', $event->getKey())->whereNotNull('updated_by')->get() as $draft) {
            $note($draft->getRawOriginal('page'), $draft->updated_at, (int) $draft->updated_by);
        }

        foreach ($this->pages->all() as $page) {
            $record = $this->pages->record($page);

            if ($record->updated_by !== null) {
                $note($page->key(), $record->updated_at, $record->updated_by);
            }
        }

        $written = EventBlock::query()->where('event_id', $event->getKey())
            ->toBase()->selectRaw('page, max(updated_at) as changed_at')->groupBy('page')->get();

        foreach ($written as $row) {
            if (! isset($found[$row->page]) && $row->changed_at !== null) {
                $note($row->page, Carbon::parse($row->changed_at), null);
            }
        }

        $names = User::query()->whereKey(array_filter(array_column($found, 'user')))->pluck('name', 'id');

        return array_map(fn (array $change) => ['at' => $change['at'], 'by' => $names[$change['user'] ?? 0] ?? null], $found);
    }

    /** @return array<string, array<string, true>> */
    private function menuPlaces(): array
    {
        $places = [];

        foreach (MenuItem::query()->where('is_visible', true)->get() as $item) {
            $places[$item->link][$item->menu_column_id === null ? 'Menu' : 'Footer'] = true;
        }

        if ($this->settings->get('header_button_enabled') === '1') {
            $places[$this->settings->get('header_button_link')]['Menu'] = true;
        }

        return $places;
    }

    /** @param array<string, array<string, true>> $places */
    private function menuText(SitePage $page, array $places): string
    {
        $found = [];

        foreach ($places as $link => $where) {
            $path = str_starts_with($link, '/') ? (string) parse_url($link, PHP_URL_PATH) : null;

            if ($link === 'page:'.$page->key() || ($path !== null && '/'.trim($path, '/') === $page->path())) {
                $found += $where;
            }
        }

        return match (true) {
            isset($found['Menu'], $found['Footer']) => 'Menu en footer',
            isset($found['Menu']) => 'Menu',
            isset($found['Footer']) => 'Footer',
            default => 'Nee',
        };
    }
}
