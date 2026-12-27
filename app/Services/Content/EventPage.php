<?php

namespace App\Services\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Support\Content\DefaultBlocks;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * A public page of an edition: its visible blocks and what those blocks show. The public
 * controllers use it for the current edition, the panel preview for any edition:
 * app(EventPage::class)->view(BlockPage::Home, $event, preview: true).
 */
class EventPage
{
    /**
     * @param  Collection<int, EventBlock>|null  $blocks  as in data()
     * @param  array<string, mixed>  $extra  what only the controller knows, such as the ticket of
     *                                       the confirmation page
     */
    public function view(BlockPage $page, ?Event $event, bool $preview = false, ?Collection $blocks = null, array $extra = []): View
    {
        $data = array_merge($this->data($page, $event, $blocks), $extra);

        return view('pages.show', [
            'page' => $page,
            'event' => $data['event'],
            'blocks' => $data['blocks'],
            // What the blocks show besides their own texts.
            'data' => Arr::except($data, ['event', 'blocks']),
            'preview' => $preview,
        ]);
    }

    /**
     * Only the data the visible blocks ask for is queried.
     *
     * @param  Collection<int, EventBlock>|null  $blocks  other blocks than the published ones, as the
     *                                                    visual editor shows them
     * @return array<string, mixed>
     */
    public function data(BlockPage $page, ?Event $event, ?Collection $blocks = null): array
    {
        $blocks ??= $this->blocks($page, $event);
        $has = fn (BlockType $type): bool => $blocks->contains(fn (EventBlock $block) => $block->type === $type);
        $open = (bool) $event?->signups_open;

        // Places are only offered, and the call to action only shown, while the signups are open.
        $classrooms = $open && ($has(BlockType::Places) || $has(BlockType::SignupForm))
            ? Classroom::query()->withOccupancy($event)->orderBy('number')->get()
            : collect();

        return [
            'event' => $event,
            'blocks' => $blocks,
            // Calendar days; negative when the edition has passed.
            'daysLeft' => $event ? (int) round(today()->diffInDays($event->starts_at->copy()->startOfDay())) : null,
            'games' => $event && ($has(BlockType::Competitions) || $has(BlockType::CompetitionForm))
                ? $event->competitionGames()->orderBy('competition_games.id')->get()
                : collect(),
            'classrooms' => $classrooms,
            'signupCount' => $open && $has(BlockType::CallToAction) ? $event->signups()->count() : 0,
            'sponsors' => $has(BlockType::Sponsors) ? Sponsor::query()->orderBy('id')->get() : collect(),
            'timelineItems' => $has(BlockType::Timeline)
                ? TimelineItem::query()->orderBy('happened_on')->orderBy('id')->get()
                : collect(),
            'ticket' => null,
        ];
    }

    /**
     * The visible blocks. Without any edition the site shows the standard content, and so does a page
     * that needs content and has no blocks at all. A form is never missing from its page.
     */
    private function blocks(BlockPage $page, ?Event $event): Collection
    {
        if ($event === null) {
            return DefaultBlocks::for($page)->toBase();
        }

        $query = $event->blocks()->with('items')->forPage($page)->ordered();

        if (! $page->needsContent()) {
            return $query->visible()->get()->toBase();
        }

        $blocks = $query->get()->toBase();

        if ($blocks->isEmpty()) {
            return DefaultBlocks::for($page)->toBase();
        }

        $missing = DefaultBlocks::for($page)->toBase()->filter(fn (EventBlock $default) => $default->type->isFixed()
            && ! $blocks->contains(fn (EventBlock $block) => $block->type === $default->type));

        return $blocks->filter(fn (EventBlock $block) => $block->is_visible)->merge($missing)->values();
    }
}
