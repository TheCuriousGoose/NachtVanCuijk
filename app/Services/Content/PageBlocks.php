<?php

namespace App\Services\Content;

use App\Enums\BlockPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Services\Images\ImageUploads;
use App\Support\Content\DefaultBlocks;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The blocks of an edition outside the visual editor: the standard content, the copy for a new
 * edition and the photo files. Every change locks the edition, so that two people working at once
 * cannot mix up a page.
 */
class PageBlocks
{
    public function __construct(private ImageUploads $uploads) {}

    /** @param  list<BlockPage>|null  $pages  all pages when not given */
    public function createDefaults(Event $event, ?array $pages = null): void
    {
        $this->locked($event, function () use ($event, $pages): void {
            foreach ($pages ?? BlockPage::cases() as $page) {
                foreach (DefaultBlocks::for($page) as $block) {
                    $this->saveCopy($block, $event);
                }
            }
        });
    }

    /**
     * A page with a form or the terms never stands empty: gives the edition the standard blocks when
     * it has none for the page, or the form when only that is missing. Visitors see the same either
     * way; this makes the panel show what they see.
     */
    public function ensure(Event $event, BlockPage $page): void
    {
        if (! $page->needsContent() || ! $this->lacksContent($event, $page)) {
            return;
        }

        $this->locked($event, function () use ($event, $page): void {
            if (! $this->onPage($event, $page)->exists()) {
                $this->createDefaults($event, [$page]);

                return;
            }

            foreach (DefaultBlocks::for($page) as $block) {
                if ($block->type->isFixed() && ! $this->onPage($event, $page)->where('type', $block->type->value)->exists()) {
                    $block->position = $this->onPage($event, $page)->max('position') + 1;
                    $this->saveCopy($block, $event);
                }
            }
        });
    }

    /**
     * Gives the new edition its own copy of every page. The photo files are shared until one of
     * the two gets another photo. An edition without blocks gives the standard content.
     */
    public function copy(Event $from, Event $to): void
    {
        $this->locked($to, function () use ($from, $to): void {
            $blocks = $from->blocks()->with('items')->orderBy('page')->ordered()->get();

            if ($blocks->isEmpty()) {
                $this->createDefaults($to);

                return;
            }

            foreach ($blocks as $block) {
                $this->saveCopy($block, $to);
            }
        });
    }

    /** @return list<string> Every image of the pages and drafts of an edition, to release after deleting it. */
    public function imagesOfEvent(Event $event): array
    {
        return $event->blocks()->with('items')->get()
            ->flatMap(fn (EventBlock $block) => $block->imagePaths())
            ->merge(EventPageDraft::imagesOfEvent($event))
            ->unique()->values()->all();
    }

    /**
     * Deletes uploaded files that no block, item or draft of the visual editor needs any more,
     * after the surrounding transaction is committed. Bundled files in public/images stay.
     *
     * @param  iterable<string|null>  $paths
     */
    public function release(iterable $paths): void
    {
        $paths = collect($paths)->filter()->unique()->values();

        DB::afterCommit(function () use ($paths): void {
            foreach ($paths as $path) {
                $used = EventBlock::query()->where('image_path', $path)->exists()
                    || EventBlockItem::query()->where('image_path', $path)->exists()
                    || EventPageDraft::uses($path);

                if (! $used) {
                    $this->uploads->delete($path, 'blocks');
                }
            }
        });
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function locked(Event $event, Closure $change): mixed
    {
        return DB::transaction(function () use ($event, $change): mixed {
            Event::query()->whereKey($event->getKey())->lockForUpdate()->first();

            return $change();
        }, attempts: 3);
    }

    private function saveCopy(EventBlock $block, Event $event): EventBlock
    {
        $copy = $block->replicate(['event_id']);
        $copy->setRelations([]);
        $copy->event_id = $event->getKey();
        $copy->save();

        foreach ($block->items as $item) {
            $itemCopy = $item->replicate(['event_block_id']);
            $itemCopy->event_block_id = $copy->getKey();
            $itemCopy->save();
        }

        return $copy;
    }

    private function lacksContent(Event $event, BlockPage $page): bool
    {
        $types = $this->onPage($event, $page)->get(['type'])->map(fn (EventBlock $block) => $block->type);

        return $types->isEmpty()
            || DefaultBlocks::for($page)->contains(fn (EventBlock $block) => $block->type->isFixed() && ! $types->containsStrict($block->type));
    }

    /** @return Builder<EventBlock> */
    private function onPage(Event $event, BlockPage $page): Builder
    {
        return EventBlock::query()->where('event_id', $event->getKey())->forPage($page);
    }
}
