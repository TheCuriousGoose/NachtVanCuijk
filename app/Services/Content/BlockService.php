<?php

namespace App\Services\Content;

use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Models\HiddenEventPage;
use App\Services\Images\ImageUploadService;
use App\Support\Content\DefaultBlockBuilder;
use App\Support\Content\SitePage;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BlockService
{
    public function __construct(private ImageUploadService $uploads) {}

    /** @param list<StandardPage>|null $pages */
    public function createDefaults(Event $event, ?array $pages = null): void
    {
        $this->locked($event, function () use ($event, $pages): void {
            foreach ($pages ?? StandardPage::cases() as $page) {
                foreach (DefaultBlockBuilder::for($page) as $block) {
                    $this->saveCopy($block, $event);
                }
            }
        });
    }

    public function ensure(Event $event, SitePage $page): void
    {
        if (! $page instanceof StandardPage || ! $page->needsContent() || ! $this->lacksContent($event, $page)) {
            return;
        }

        $this->locked($event, function () use ($event, $page): void {
            if (! $this->onPage($event, $page)->exists()) {
                $this->createDefaults($event, [$page]);

                return;
            }

            foreach (DefaultBlockBuilder::for($page) as $block) {
                if ($block->type->isFixed() && ! $this->onPage($event, $page)->where('type', $block->type->value)->exists()) {
                    $block->position = $this->onPage($event, $page)->max('position') + 1;
                    $this->saveCopy($block, $event);
                }
            }
        });
    }

    public function copy(Event $from, Event $to): void
    {
        $this->locked($to, function () use ($from, $to): void {
            foreach (HiddenEventPage::query()->where('event_id', $from->getKey())->pluck('page') as $page) {
                HiddenEventPage::query()->firstOrCreate(['event_id' => $to->getKey(), 'page' => $page]);
            }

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

    /** @return list<string> */
    public function imagesOfEvent(Event $event): array
    {
        return $event->blocks()->with('items')->get()
            ->flatMap(fn (EventBlock $block) => $block->imagePaths())
            ->merge(EventPageDraft::imagesOfEvent($event))
            ->unique()->values()->all();
    }

    /** @param iterable<string|null> $paths */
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

    private function lacksContent(Event $event, StandardPage $page): bool
    {
        $types = $this->onPage($event, $page)->get(['type'])->map(fn (EventBlock $block) => $block->type);

        return $types->isEmpty()
            || DefaultBlockBuilder::for($page)->contains(fn (EventBlock $block) => $block->type->isFixed() && ! $types->containsStrict($block->type));
    }

    /** @return Builder<EventBlock> */
    private function onPage(Event $event, SitePage $page): Builder
    {
        return EventBlock::query()->where('event_id', $event->getKey())->forPage($page);
    }
}
