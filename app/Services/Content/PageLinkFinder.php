<?php

namespace App\Services\Content;

use App\Models\Event;
use App\Models\EventBlock;
use App\Models\Page;
use App\Models\PageRedirect;
use App\Support\Content\SitePage;
use App\Support\Settings\MenuLink;

class PageLinkFinder
{
    public function __construct(private readonly PageService $pages) {}

    /** @return list<array{holder: SitePage, block: string, path: string, target: ?SitePage}> */
    public function broken(Event $event): array
    {
        $targets = $this->targets();
        $found = [];

        foreach (EventBlock::query()->with('items')->where('event_id', $event->getKey())->visible()->ordered()->get() as $block) {
            $holder = $this->pages->find($block->getRawOriginal('page'));

            if ($holder === null) {
                continue;
            }

            foreach ($this->paths($block) as $path) {
                $target = $targets[$path] ?? null;
                $works = $target === null ? $this->leadsElsewhere($path) : $this->pages->isAvailable($target, $event);

                if (! $works) {
                    $found[$holder->key().' '.$block->type->value.' '.$path] = ['holder' => $holder, 'block' => $block->type->label(), 'path' => $path, 'target' => $target];
                }
            }
        }

        return array_values($found);
    }

    public function warningFor(SitePage $target, Event $current, ?Event $active): ?string
    {
        $found = [];

        foreach (array_filter([$current, $active?->is($current) ? null : $active]) as $event) {
            foreach ($this->broken($event) as $link) {
                if ($link['target']?->key() === $target->key()) {
                    $where = $event->is($current) ? $link['block'] : $link['block'].', '.$event->formatted_date;
                    $found[] = $this->pages->label($link['holder']).' ('.$where.')';
                }
            }
        }

        return $found === [] ? null : 'Let op: hier staat nog een link naar deze pagina: '.implode(', ', array_unique($found)).'. Aan de teksten is niets veranderd.';
    }

    /** @return array<string, SitePage> */
    private function targets(): array
    {
        $targets = $this->pages->trashed()->mapWithKeys(fn (Page $page) => ['/'.$page->restore_slug => $page])->all();

        foreach ($this->pages->all() as $page) {
            $targets[$page->path()] = $page;
        }

        return $targets;
    }

    private function leadsElsewhere(string $path): bool
    {
        return MenuLink::pathExists($path) || PageRedirect::query()->where('old_slug', ltrim($path, '/'))->exists();
    }

    /** @return list<string> */
    private function paths(EventBlock $block): array
    {
        $links = [$block->button_url, ...$this->linksIn($block->body)];

        foreach ($block->items as $item) {
            $links = [...$links, $item->link_url, ...$this->linksIn($item->body)];
        }

        $paths = [];

        foreach ($links as $link) {
            if ($link !== null && str_starts_with($link, '/') && ! str_starts_with($link, '//')) {
                $paths[] = '/'.trim((string) parse_url($link, PHP_URL_PATH), '/');
            }
        }

        return array_values(array_unique($paths));
    }

    /** @return list<string> */
    private function linksIn(?string $text): array
    {
        preg_match_all(PageLinkRewriter::TEXT_LINK, (string) $text, $matches);

        return $matches[2];
    }
}
