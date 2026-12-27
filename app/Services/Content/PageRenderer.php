<?php

namespace App\Services\Content;

use App\Enums\BlockType;
use App\Enums\StandardPage;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Services\Cache\PublicContentCache;
use App\Support\Content\DefaultBlockBuilder;
use App\Support\Content\SitePage;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class PageRenderer
{
    public function __construct(private readonly PageService $pages, private readonly PublicContentCache $content) {}

    /**
     * @param  Collection<int, EventBlock>|null  $blocks
     * @param  array<string, mixed>  $extra
     */
    public function view(SitePage $page, ?Event $event, bool $preview = false, ?Collection $blocks = null, array $extra = []): View
    {
        $data = array_merge($this->data($page, $event, $blocks), $extra);

        return view('pages.show', [
            'page' => $page,
            'title' => $this->pages->title($page),
            'description' => $this->pages->description($page, $data['event']),
            'event' => $data['event'],
            'blocks' => $data['blocks'],
            'data' => Arr::except($data, ['event', 'blocks']),
            'preview' => $preview,
        ]);
    }

    /**
     * @param  Collection<int, EventBlock>|null  $blocks
     * @return array<string, mixed>
     */
    public function data(SitePage $page, ?Event $event, ?Collection $blocks = null): array
    {
        $blocks ??= $this->blocks($page, $event);
        $has = fn (BlockType $type): bool => $blocks->contains(fn (EventBlock $block) => $block->type === $type);
        $open = (bool) $event?->signups_open;

        $classrooms = $open && ($has(BlockType::Places) || $has(BlockType::SignupForm))
            ? Classroom::query()->withOccupancy($event)->orderBy('number')->get()
            : collect();

        return [
            'event' => $event,
            'blocks' => $blocks,
            'daysLeft' => $event ? (int) round(today()->diffInDays($event->starts_at->copy()->startOfDay())) : null,
            'games' => $event && ($has(BlockType::Competitions) || $has(BlockType::CompetitionForm))
                ? $this->content->models("games.{$event->getKey()}", $event->competitionGames()->orderBy('competition_games.id'))
                : collect(),
            'classrooms' => $classrooms,
            'signupCount' => $open && $has(BlockType::CallToAction) ? $event->signups()->count() : 0,
            'sponsors' => $has(BlockType::Sponsors) ? $this->content->models('sponsors', Sponsor::query()->orderBy('id')) : collect(),
            'timelineItems' => $has(BlockType::Timeline)
                ? $this->content->models('timeline', TimelineItem::query()->orderBy('happened_on')->orderBy('id'))
                : collect(),
            'ticket' => null,
        ];
    }

    private function blocks(SitePage $page, ?Event $event): Collection
    {
        $defaults = fn (): Collection => $page instanceof StandardPage ? DefaultBlockBuilder::for($page)->toBase() : new Collection;

        if ($event === null) {
            return $defaults();
        }

        $blocks = $this->saved($page, $event);

        if (! $page->needsContent()) {
            return $blocks->where('is_visible', true)->values();
        }

        if ($blocks->isEmpty()) {
            return $defaults();
        }

        $missing = $defaults()->filter(fn (EventBlock $default) => $default->type->isFixed()
            && ! $blocks->contains(fn (EventBlock $block) => $block->type === $default->type));

        return $blocks->filter(fn (EventBlock $block) => $block->is_visible)->merge($missing)->values();
    }

    /** @return Collection<int, EventBlock> */
    private function saved(SitePage $page, Event $event): Collection
    {
        $rows = $this->content->remember("blocks.{$event->getKey()}.{$page->key()}", fn () => $event->pageBlocks($page)->get()
            ->map(fn (EventBlock $block) => [$block->getAttributes(), $block->items->map->getAttributes()->all()])
            ->all());

        return collect($rows)->map(fn (array $row) => EventBlock::hydrate([$row[0]])[0]->setRelation('items', EventBlockItem::hydrate($row[1])));
    }
}
