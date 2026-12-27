<?php

namespace App\Services\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Services\Images\ImageUploads;
use App\Support\Content\DefaultBlocks;
use App\Support\Content\FixedBlocks;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Creating, copying, ordering and removing blocks. Every change locks the edition, so that the
 * positions of a page stay 1, 2, 3 and so on when two people work at once.
 */
class PageBlocks
{
    public function __construct(private ImageUploads $uploads, private FixedBlocks $fixed) {}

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

    /**
     * A new, empty block at the end of the page; the hero goes to the top.
     *
     * @return EventBlock|null null when the page cannot have (another) block of this type
     */
    public function add(Event $event, BlockPage $page, BlockType $type): ?EventBlock
    {
        return $this->locked($event, function () use ($event, $page, $type): ?EventBlock {
            if (! $this->canAdd($event, $page, $type)) {
                return null;
            }

            $block = $event->blocks()->create([
                'page' => $page,
                'type' => $type,
                'position' => $type === BlockType::Hero ? 0 : $this->onPage($event, $page)->max('position') + 1,
                'title' => $type === BlockType::Hero ? 'Nacht van Cuijk' : null,
            ]);
            $this->renumber($event, $page);

            return $block->refresh();
        });
    }

    public function canAdd(Event $event, BlockPage $page, BlockType $type): bool
    {
        return $type->allowedOn($page)
            && ! (($type->isSingle() || $this->fixed->isFixed($type)) && $this->onPage($event, $page)->where('type', $type->value)->exists());
    }

    /**
     * Saves the form of a block with its items. New photos are written first and removed again
     * when saving fails; replaced photos are removed once nothing shows them any more.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array{id: ?int, remove: bool, attributes: array<string, mixed>, image: ?UploadedFile, remove_image: bool, field: string}>  $rows  in the order of the form
     * @param  array{int, int}|null  $move  an item and -1 (up) or 1 (down)
     */
    public function save(EventBlock $block, array $attributes, ?UploadedFile $image, bool $removeImage, array $rows, ?array $move = null): void
    {
        $stored = [];
        $store = function (UploadedFile $file, string $field) use (&$stored): string {
            return $stored[] = $this->uploads->store($file, 'blocks', $field);
        };

        try {
            if ($image !== null) {
                $attributes['image_path'] = $store($image, 'image');
            } elseif ($removeImage) {
                $attributes['image_path'] = null;
            }

            foreach ($rows as $index => $row) {
                if ($row['remove']) {
                    continue;
                }

                if ($row['image'] !== null) {
                    $rows[$index]['attributes']['image_path'] = $store($row['image'], $row['field']);
                } elseif ($row['remove_image']) {
                    $rows[$index]['attributes']['image_path'] = null;
                }
            }

            $this->locked($block->event, function () use ($block, $attributes, $rows, $move): void {
                // Read again: a retry after a deadlock must not think it has saved already.
                $current = EventBlock::query()->with('items')->findOrFail($block->getKey());
                $before = $current->imagePaths();
                $current->update($attributes);
                $this->saveItems($current, $rows, $move);
                $this->release($before);
            });
        } catch (Throwable $exception) {
            foreach ($stored as $path) {
                $this->uploads->delete($path, 'blocks');
            }

            throw $exception;
        }
    }

    /**
     * One place up (-1) or down (1). The hero stays first.
     *
     * @return bool false when the block cannot move that way
     */
    public function move(EventBlock $block, int $direction): bool
    {
        $event = $block->event;

        return $this->locked($event, function () use ($event, $block, $direction): bool {
            $blocks = $this->onPage($event, $block->page)->ordered()->get()->values()->all();
            $from = array_search($block->getKey(), array_map(fn (EventBlock $other) => $other->getKey(), $blocks), true);
            $to = $from === false ? false : $from + ($direction < 0 ? -1 : 1);

            if ($to === false || ! isset($blocks[$to])
                || $blocks[$from]->type === BlockType::Hero || $blocks[$to]->type === BlockType::Hero) {
                return false;
            }

            [$blocks[$from], $blocks[$to]] = [$blocks[$to], $blocks[$from]];
            $this->number($blocks);

            return true;
        });
    }

    /**
     * Shows or hides a block.
     *
     * @return string|null why it cannot be hidden
     */
    public function setVisible(EventBlock $block, bool $visible): ?string
    {
        if ($block->type === BlockType::Hero) {
            return 'De openingsfoto blijft altijd zichtbaar.';
        }

        if (! $visible && $this->fixed->isFixed($block->type)) {
            return 'Dit blok hoort vast bij deze pagina en blijft zichtbaar.';
        }

        $block->update(['is_visible' => $visible]);

        return null;
    }

    /** @return EventBlock|null a copy right under the block, or null when there can be only one */
    public function duplicate(EventBlock $block): ?EventBlock
    {
        $event = $block->event;

        return $this->locked($event, function () use ($event, $block): ?EventBlock {
            if ($block->type->isSingle() || $this->fixed->isFixed($block->type)) {
                return null;
            }

            $blocks = $this->onPage($event, $block->page)->ordered()->get()->values()->all();
            $copy = $this->saveCopy($block->load('items'), $event);
            $at = array_search($block->getKey(), array_map(fn (EventBlock $other) => $other->getKey(), $blocks), true);
            array_splice($blocks, $at + 1, 0, [$copy]);
            $this->number($blocks);

            return $copy;
        });
    }

    /** @return bool false for the hero and fixed blocks, which can be changed but not removed */
    public function delete(EventBlock $block): bool
    {
        if ($block->type === BlockType::Hero || $this->fixed->isFixed($block->type)) {
            return false;
        }

        $event = $block->event;

        $this->locked($event, function () use ($event, $block): void {
            $current = EventBlock::query()->with('items')->find($block->getKey());

            if ($current === null) {
                return;
            }

            $images = $current->imagePaths();
            $current->delete();
            $this->renumber($event, $block->page);
            $this->release($images);
        });

        return true;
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

    /** @param  array<int, array<string, mixed>>  $rows */
    private function saveItems(EventBlock $block, array $rows, ?array $move): void
    {
        $existing = $block->items->keyBy('id');
        $order = [];
        $new = [];

        foreach ($rows as $row) {
            if ($row['id'] !== null) {
                $item = $existing->pull($row['id']);

                if ($item === null) {
                    continue;
                }

                if ($row['remove']) {
                    $item->delete();

                    continue;
                }

                $item->fill($row['attributes'])->save();
                $order[] = $item;
            } elseif ($row['remove']) {
                continue;
            } else {
                $new[] = $block->items()->create($row['attributes'] + ['position' => 0]);
            }
        }

        // Items that were not on the form, added by someone else meanwhile, stay before the new ones.
        $order = [...$order, ...$existing->values()->all(), ...$new];

        if ($move !== null) {
            [$id, $direction] = $move;
            $from = array_search($id, array_map(fn (EventBlockItem $item) => $item->getKey(), $order), true);

            if ($from !== false && isset($order[$from + $direction])) {
                [$order[$from], $order[$from + $direction]] = [$order[$from + $direction], $order[$from]];
            }
        }

        foreach ($order as $index => $item) {
            if ($item->position !== $index + 1) {
                $item->update(['position' => $index + 1]);
            }
        }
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

    private function renumber(Event $event, BlockPage $page): void
    {
        $this->number($this->onPage($event, $page)->ordered()->get()->all());
    }

    /** @param  array<int, EventBlock>  $blocks in the order they must get */
    private function number(array $blocks): void
    {
        foreach (array_values($blocks) as $index => $block) {
            if ($block->position !== $index + 1) {
                $block->update(['position' => $index + 1]);
            }
        }
    }
}
