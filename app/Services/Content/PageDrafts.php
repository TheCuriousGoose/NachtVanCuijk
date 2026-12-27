<?php

namespace App\Services\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Exceptions\DraftConflict;
use App\Exceptions\DraftInvalid;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Services\Images\ImageUploads;
use App\Support\Content\BlockLayout;
use App\Support\Content\EditorMarkup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * The unpublished changes of the visual editor, one draft per page of an edition. Every write locks
 * the edition, like PageBlocks does, and is refused when the page changed elsewhere meanwhile.
 */
class PageDrafts
{
    /** Uploading is throttled too; this stops one draft from filling the disk. */
    public const MAX_UPLOADS = 200;

    private const UPLOAD_FOLDER = 'blocks';

    public function __construct(
        private PageBlocks $pages,
        private DraftBlocks $blocks,
        private EventPage $eventPage,
        private ImageUploads $uploads,
    ) {}

    /**
     * For opening the editor. Without a draft it notes which published page the editor is given, so
     * that a later change elsewhere is noticed.
     *
     * @return array{revision: int, hasDraft: bool, liveChanged: bool, blocks: list<array<string, mixed>>}
     */
    public function open(Event $event, BlockPage $page): array
    {
        $this->pages->ensure($event, $page);

        return $this->pages->locked($event, function () use ($event, $page): array {
            $live = $event->pageBlocks($page)->get();
            $base = $this->blocks->fingerprint($live);
            $draft = $this->findForWriting($event, $page);

            if (! $draft->hasDraft() && ($draft->content['base'] ?? null) !== $base) {
                $draft->content = ['base' => $base] + $draft->content;
                $draft->revision++;
                $draft->save();
            }

            return [
                'revision' => $draft->revision,
                'hasDraft' => $draft->hasDraft(),
                'liveChanged' => $draft->hasDraft() && $draft->content['base'] !== $base,
                'blocks' => $draft->blocks() ?? $this->blocks->fromModels($live),
            ];
        });
    }

    /**
     * Autosave.
     *
     * @param  array<mixed>  $input
     *
     * @throws DraftConflict|DraftInvalid
     */
    public function save(Event $event, BlockPage $page, int $revision, array $input, ?int $userId): EventPageDraft
    {
        return $this->pages->locked($event, function () use ($event, $page, $revision, $input, $userId): EventPageDraft {
            $live = $event->pageBlocks($page)->get();
            $base = $this->blocks->fingerprint($live);
            $draft = $this->findForWriting($event, $page);
            $check = fn (): array => $this->blocks->check($input, $page, $live, $this->allowedImages($event, $draft), complete: false);

            // The same save again after a lost answer, for example when the connection dropped.
            if ($draft->revision === $revision + 1 && $userId !== null && $draft->updated_by === $userId
                && $draft->hasDraft() && $draft->blocks() === $check()) {
                return $draft;
            }

            $this->assertCurrent($draft, $revision, $base);

            $draft->content = ['blocks' => $check(), 'base' => $base] + $draft->content;
            $draft->revision++;
            $draft->updated_by = $userId;
            $draft->save();

            return $draft;
        });
    }

    /**
     * Keeps an uploaded photo with the draft. It does not change the revision.
     *
     * @return string the path to store
     */
    public function upload(Event $event, BlockPage $page, UploadedFile $file): string
    {
        // Outside the transaction: resizing takes a while and may not run twice.
        $path = $this->uploads->store($file, self::UPLOAD_FOLDER, 'photo');

        try {
            $this->pages->locked($event, function () use ($event, $page, $path): void {
                $draft = $this->findForWriting($event, $page);

                if (count($draft->uploads()) >= self::MAX_UPLOADS) {
                    throw new DraftInvalid(['photo' => ['Er staan te veel nieuwe foto\'s in dit concept. Werk de pagina eerst bij.']]);
                }

                $draft->content = ['uploads' => array_values(array_unique([...$draft->uploads(), $path]))] + $draft->content;
                $draft->save();
            });
        } catch (Throwable $exception) {
            $this->uploads->delete($path, self::UPLOAD_FOLDER);

            throw $exception;
        }

        return $path;
    }

    /**
     * Writes the draft to the published blocks in one transaction, keeping the ids of blocks and
     * items, and ends the draft.
     *
     * @return array{revision: int, published: bool, blocks: list<array<string, mixed>>}
     *
     * @throws DraftConflict|DraftInvalid
     */
    public function publish(Event $event, BlockPage $page, int $revision, ?int $userId): array
    {
        return $this->pages->locked($event, function () use ($event, $page, $revision, $userId): array {
            $live = $event->pageBlocks($page)->get();
            $draft = $this->findForWriting($event, $page);

            if (! $draft->hasDraft()) {
                $this->assertCurrent($draft, $revision);

                return ['revision' => $draft->revision, 'published' => false, 'blocks' => $this->blocks->fromModels($live)];
            }

            $this->assertCurrent($draft, $revision, $this->blocks->fingerprint($live));

            $blocks = $this->blocks->check($draft->blocks(), $page, $live, $this->allowedImages($event, $draft), complete: true);
            $before = $live->flatMap->imagePaths()->unique()->values()->all();
            $previous = $draft->images();

            $this->apply($blocks, $event, $page, $live);

            $published = $event->pageBlocks($page)->get();
            $this->finish($draft, $published, $userId);
            // Photos that left the page, and uploads that did not make it.
            $this->pages->release([...$before, ...$previous]);

            return ['revision' => $draft->revision, 'published' => true, 'blocks' => $this->blocks->fromModels($published)];
        });
    }

    /**
     * Throws the draft away and returns to the published page.
     *
     * @return array{revision: int, blocks: list<array<string, mixed>>}
     *
     * @throws DraftConflict
     */
    public function discard(Event $event, BlockPage $page, int $revision, ?int $userId): array
    {
        return $this->pages->locked($event, function () use ($event, $page, $revision, $userId): array {
            $live = $event->pageBlocks($page)->get();
            $draft = $this->findForWriting($event, $page);
            $this->assertCurrent($draft, $revision);
            $previous = $draft->images();

            $this->finish($draft, $live, $userId);
            $this->pages->release($previous);

            return ['revision' => $draft->revision, 'blocks' => $this->blocks->fromModels($live)];
        });
    }

    public function hasDraft(Event $event, BlockPage $page): bool
    {
        return (bool) $this->find($event, $page)->first()?->hasDraft();
    }

    /** @return list<BlockPage> the pages of this edition with unpublished changes */
    public function pagesWithDraft(Event $event): array
    {
        return EventPageDraft::query()->where('event_id', $event->getKey())->get()
            ->filter(fn (EventPageDraft $draft) => $draft->hasDraft())
            ->map(fn (EventPageDraft $draft) => $draft->page)
            ->values()->all();
    }

    /**
     * The page as it is being edited: the draft, else what is published.
     *
     * @return Collection<int, EventBlock>
     */
    public function current(Event $event, BlockPage $page): Collection
    {
        $blocks = $this->find($event, $page)->first()?->blocks()
            ?? $this->blocks->fromModels($event->pageBlocks($page)->get());

        return $this->blocks->toModels($blocks, $event, $page);
    }

    /**
     * Unsaved blocks from the browser, checked, to render them.
     *
     * @param  array<mixed>  $input
     * @return Collection<int, EventBlock>
     *
     * @throws DraftInvalid
     */
    public function preview(Event $event, BlockPage $page, array $input): Collection
    {
        $live = $event->pageBlocks($page)->get();
        $images = $this->allowedImages($event, $this->find($event, $page)->first());

        return $this->blocks->toModels($this->blocks->check($input, $page, $live, $images, complete: false), $event, $page);
    }

    /**
     * Each block rendered with the editor attributes, hidden blocks too. Heading level and the side
     * of a photo follow the visible blocks, as on the public page.
     *
     * @param  Collection<int, EventBlock>  $blocks
     * @return array{html: array<string, string>, headed: bool, overlay: bool}
     */
    public function render(Event $event, BlockPage $page, Collection $blocks): array
    {
        $layout = BlockLayout::of($blocks);
        $editor = new EditorMarkup(true, $event);
        $data = $this->eventPage->data($page, $event, $blocks->toBase()) + ['editor' => $editor, 'preview' => false];
        $html = [];

        foreach ($blocks->values() as $index => $block) {
            [$heading, $reverse] = $layout['blocks'][$index];

            $html[$block->editor_key] = trim(view('components.editor.block', [
                'block' => $block,
                'event' => $event,
                'data' => $data,
                'page' => $page->value,
                'heading' => $heading,
                'reverse' => $reverse,
            ])->render());
        }

        return ['html' => $html, 'headed' => $layout['headed'], 'overlay' => $layout['overlay']];
    }

    /** @return Builder<EventPageDraft> */
    private function find(Event $event, BlockPage $page): Builder
    {
        return EventPageDraft::query()->where('event_id', $event->getKey())->where('page', $page->value);
    }

    /** The row of this page, locked; a new, unsaved one the first time. */
    private function findForWriting(Event $event, BlockPage $page): EventPageDraft
    {
        return $this->find($event, $page)->lockForUpdate()->first()
            ?? new EventPageDraft(['event_id' => $event->getKey(), 'page' => $page, 'revision' => 0, 'content' => []]);
    }

    /**
     * @param  string|null  $live  the fingerprint of the published page, when that must not have changed
     *
     * @throws DraftConflict
     */
    private function assertCurrent(EventPageDraft $draft, int $revision, ?string $live = null): void
    {
        if ($draft->revision !== $revision) {
            throw DraftConflict::draft();
        }

        if ($live !== null && isset($draft->content['base']) && $draft->content['base'] !== $live) {
            throw DraftConflict::live();
        }
    }

    /**
     * Ends the draft. The row stays, so that an editor still open elsewhere cannot overwrite.
     *
     * @param  Collection<int, EventBlock>  $live  the published page from now on
     */
    private function finish(EventPageDraft $draft, Collection $live, ?int $userId): void
    {
        $draft->content = ['blocks' => null, 'base' => $this->blocks->fingerprint($live), 'uploads' => []];
        $draft->revision++;
        $draft->updated_by = $userId;
        $draft->save();
    }

    /** @return list<string> photos of this edition, and those uploaded or already used in this draft */
    private function allowedImages(Event $event, ?EventPageDraft $draft): array
    {
        return [
            ...EventBlock::query()->where('event_id', $event->getKey())->whereNotNull('image_path')->pluck('image_path'),
            ...EventBlockItem::query()->whereNotNull('image_path')
                ->whereHas('block', fn ($query) => $query->where('event_id', $event->getKey()))
                ->pluck('image_path'),
            ...($draft?->images() ?? []),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $blocks  checked for publishing
     * @param  Collection<int, EventBlock>  $live
     */
    private function apply(array $blocks, Event $event, BlockPage $page, Collection $live): void
    {
        $existing = $live->keyBy('id');

        foreach ($blocks as $index => $data) {
            $type = BlockType::from($data['type']);
            $block = $data['id'] === null
                ? (new EventBlock(['event_id' => $event->getKey(), 'page' => $page, 'type' => $type]))->setRelation('items', new Collection)
                : $existing->pull($data['id']);

            $block->fill(['is_visible' => $data['visible'], 'position' => $index + 1]);
            $this->fillFields($block, $data, $type->fields());
            $block->save();

            if ($type->itemFields() === []) {
                continue;
            }

            $items = $block->items->keyBy('id');

            foreach ($data['items'] as $position => $row) {
                $item = $row['id'] === null
                    ? new EventBlockItem(['event_block_id' => $block->getKey()])
                    : $items->pull($row['id']);

                $item->position = $position + 1;
                $this->fillFields($item, $row, $type->itemFields());
                $item->save();
            }

            $items->each->delete();
        }

        // Their items go along through the foreign key.
        $existing->each->delete();
    }

    /**
     * Only the columns the type uses; the model saves only what differs.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $fields
     */
    private function fillFields(EventBlock|EventBlockItem $model, array $data, array $fields): void
    {
        foreach (array_diff($fields, ['image_path', 'image_alt', 'image_focus']) as $field) {
            $model->setAttribute($field, $data[$field]);
        }

        // Without a photo before and after, an old description is left alone.
        if (in_array('image_path', $fields, true) && ($data['image'] !== null || $model->image_path !== null)) {
            $model->image_path = $data['image']['path'] ?? null;
            $model->image_alt = $data['image']['alt'] ?? null;
            $model->image_focus = $data['image']['focus'] ?? null;
        }
    }
}
