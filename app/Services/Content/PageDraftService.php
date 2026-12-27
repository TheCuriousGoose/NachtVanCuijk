<?php

namespace App\Services\Content;

use App\Enums\BlockType;
use App\Exceptions\DraftConflictException;
use App\Exceptions\DraftInvalidException;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\EventPageDraft;
use App\Services\Images\ImageUploadService;
use App\Support\Content\BlockLayout;
use App\Support\Content\EditorMarkupRenderer;
use App\Support\Content\SitePage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

class PageDraftService
{
    public const MAX_UPLOADS = 200;

    private const UPLOAD_FOLDER = 'blocks';

    public function __construct(
        private BlockService $pages,
        private DraftBlockValidator $blocks,
        private PageRenderer $eventPage,
        private ImageUploadService $uploads,
    ) {}

    /** @return array{revision: int, hasDraft: bool, liveChanged: bool, blocks: list<array<string, mixed>>} */
    public function open(Event $event, SitePage $page): array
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
     * @param  array<mixed>  $input
     *
     * @throws DraftConflictException|DraftInvalidException
     */
    public function save(Event $event, SitePage $page, int $revision, array $input, ?int $userId): EventPageDraft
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

    public function upload(Event $event, SitePage $page, UploadedFile $file): string
    {
        // Outside the transaction: resizing takes a while and may not run twice.
        $path = $this->uploads->store($file, self::UPLOAD_FOLDER, 'photo');

        try {
            $this->pages->locked($event, function () use ($event, $page, $path): void {
                $draft = $this->findForWriting($event, $page);

                if (count($draft->uploads()) >= self::MAX_UPLOADS) {
                    throw new DraftInvalidException(['photo' => ['Er staan te veel nieuwe foto\'s in dit concept. Werk de pagina eerst bij.']]);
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
     * @return array{revision: int, published: bool, blocks: list<array<string, mixed>>}
     *
     * @throws DraftConflictException|DraftInvalidException
     */
    public function publish(Event $event, SitePage $page, int $revision, ?int $userId): array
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
            $this->pages->release([...$before, ...$previous]);

            return ['revision' => $draft->revision, 'published' => true, 'blocks' => $this->blocks->fromModels($published)];
        });
    }

    /**
     * @return array{revision: int, blocks: list<array<string, mixed>>}
     *
     * @throws DraftConflictException
     */
    public function discard(Event $event, SitePage $page, int $revision, ?int $userId): array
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

    public function hasDraft(Event $event, SitePage $page): bool
    {
        return (bool) $this->find($event, $page)->first()?->hasDraft();
    }

    public function copyToDraft(Event $event, SitePage $from, SitePage $to, ?int $userId): void
    {
        $source = $this->current($event, $from);

        if ($source->isEmpty()) {
            return;
        }

        $new = fn (array $part): array => ['id' => null, 'key' => 'n-'.Str::random(12)] + $part;
        $blocks = array_map(
            fn (array $block): array => $new(['items' => array_map($new, $block['items'])] + $block),
            $this->blocks->fromModels($source),
        );

        $this->pages->locked($event, function () use ($event, $to, $blocks, $userId): void {
            $draft = $this->findForWriting($event, $to);
            $draft->content = ['blocks' => $blocks, 'base' => $this->blocks->fingerprint(new Collection), 'uploads' => []];
            $draft->revision++;
            $draft->updated_by = $userId;
            $draft->save();
        });
    }

    /** @return list<string> */
    public function pagesWithDraft(Event $event): array
    {
        return EventPageDraft::query()->where('event_id', $event->getKey())->get()
            ->filter(fn (EventPageDraft $draft) => $draft->hasDraft())
            ->map(fn (EventPageDraft $draft) => $draft->getRawOriginal('page'))
            ->values()->all();
    }

    /** @return Collection<int, EventBlock> */
    public function current(Event $event, SitePage $page): Collection
    {
        $blocks = $this->find($event, $page)->first()?->blocks()
            ?? $this->blocks->fromModels($event->pageBlocks($page)->get());

        return $this->blocks->toModels($blocks, $event, $page);
    }

    /**
     * @param  array<mixed>  $input
     * @return Collection<int, EventBlock>
     *
     * @throws DraftInvalidException
     */
    public function preview(Event $event, SitePage $page, array $input): Collection
    {
        $live = $event->pageBlocks($page)->get();
        $images = $this->allowedImages($event, $this->find($event, $page)->first());

        return $this->blocks->toModels($this->blocks->check($input, $page, $live, $images, complete: false), $event, $page);
    }

    /**
     * @param  Collection<int, EventBlock>  $blocks
     * @return array{html: array<string, string>, headed: bool, overlay: bool}
     */
    public function render(Event $event, SitePage $page, Collection $blocks): array
    {
        $layout = BlockLayout::of($blocks);
        $editor = new EditorMarkupRenderer(true, $event);
        $data = $this->eventPage->data($page, $event, $blocks->toBase()) + ['editor' => $editor, 'preview' => false];
        $html = [];

        foreach ($blocks->values() as $index => $block) {
            [$heading, $reverse] = $layout['blocks'][$index];

            $html[$block->editor_key] = trim(view('components.editor.block', [
                'block' => $block,
                'event' => $event,
                'data' => $data,
                'page' => $page->key(),
                'heading' => $heading,
                'reverse' => $reverse,
            ])->render());
        }

        return ['html' => $html, 'headed' => $layout['headed'], 'overlay' => $layout['overlay']];
    }

    /** @return Builder<EventPageDraft> */
    private function find(Event $event, SitePage $page): Builder
    {
        return EventPageDraft::query()->where('event_id', $event->getKey())->where('page', $page->key());
    }

    private function findForWriting(Event $event, SitePage $page): EventPageDraft
    {
        return $this->find($event, $page)->lockForUpdate()->first()
            ?? new EventPageDraft(['event_id' => $event->getKey(), 'page' => $page, 'revision' => 0, 'content' => []]);
    }

    /** @throws DraftConflictException */
    private function assertCurrent(EventPageDraft $draft, int $revision, ?string $live = null): void
    {
        if ($draft->revision !== $revision) {
            throw DraftConflictException::draft();
        }

        if ($live !== null && isset($draft->content['base']) && $draft->content['base'] !== $live) {
            throw DraftConflictException::live();
        }
    }

    /** @param Collection<int, EventBlock> $live */
    private function finish(EventPageDraft $draft, Collection $live, ?int $userId): void
    {
        $draft->content = ['blocks' => null, 'base' => $this->blocks->fingerprint($live), 'uploads' => []];
        $draft->revision++;
        $draft->updated_by = $userId;
        $draft->save();
    }

    /** @return list<string> */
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
     * @param  list<array<string, mixed>>  $blocks
     * @param  Collection<int, EventBlock>  $live
     */
    private function apply(array $blocks, Event $event, SitePage $page, Collection $live): void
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
