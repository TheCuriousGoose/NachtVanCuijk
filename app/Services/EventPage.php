<?php

namespace App\Services;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Support\DefaultBlocks;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/**
 * A public page of an edition: its visible blocks and what those blocks show. The public
 * controllers use it for the current edition, the panel preview for any edition:
 * app(EventPage::class)->view(BlockPage::Home, $event, preview: true).
 */
class EventPage
{
    public function view(BlockPage $page, ?Event $event, bool $preview = false): View
    {
        return view("pages.{$page->value}", $this->data($page, $event) + ['preview' => $preview]);
    }

    /**
     * Only the data the visible blocks ask for is queried.
     *
     * @return array<string, mixed>
     */
    public function data(BlockPage $page, ?Event $event): array
    {
        $blocks = $this->blocks($page, $event);
        $has = fn (BlockType $type): bool => $blocks->contains(fn (EventBlock $block) => $block->type === $type);
        $open = (bool) $event?->signups_open;

        // Places are only offered, and the call to action only shown, while the signups are open.
        $classrooms = $open && $has(BlockType::Places)
            ? Classroom::query()->withOccupancy($event)->orderBy('number')->get()
            : collect();

        return [
            'event' => $event,
            'blocks' => $blocks,
            // Calendar days; negative when the edition has passed.
            'daysLeft' => $event ? (int) round(today()->diffInDays($event->starts_at->copy()->startOfDay())) : null,
            'games' => $event && $has(BlockType::Competitions)
                ? $event->competitionGames()->orderBy('competition_games.id')->get()
                : collect(),
            'classrooms' => $classrooms,
            'signupCount' => $open && $has(BlockType::CallToAction) ? $event->signups()->count() : 0,
            'sponsors' => $has(BlockType::Sponsors) ? Sponsor::query()->orderBy('id')->get() : collect(),
            'timelineItems' => $has(BlockType::Timeline)
                ? TimelineItem::query()->orderBy('happened_on')->orderBy('id')->get()
                : collect(),
        ];
    }

    /** Without any edition the site shows the standard content. */
    private function blocks(BlockPage $page, ?Event $event): Collection
    {
        if ($event === null) {
            return DefaultBlocks::for($page)->toBase();
        }

        return $event->blocks()->with('items')->forPage($page)->visible()->ordered()->get()->toBase();
    }
}
