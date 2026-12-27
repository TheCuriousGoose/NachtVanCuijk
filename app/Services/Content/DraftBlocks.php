<?php

namespace App\Services\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Exceptions\DraftInvalid;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Support\Content\BlockRules;
use App\Support\Content\FixedBlocks;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;

/**
 * The blocks of a page as the visual editor knows them: arrays with a "key" that stays the same
 * while editing. Turns published blocks into that form, checks what a browser sends back, and makes
 * unsaved models of it to render. Nothing here writes.
 */
class DraftBlocks
{
    public const MAX_BLOCKS = 100;

    private const BLOCK_TEXTS = ['title', 'body', 'button_label', 'button_url'];

    private const ITEM_TEXTS = ['title', 'body', 'icon', 'link_label', 'link_url'];

    public function __construct(private FixedBlocks $fixed) {}

    /** @return Collection<int, EventBlock> every published block of the page, hidden ones too, with items */
    public function live(Event $event, BlockPage $page): Collection
    {
        return $event->blocks()->with('items')->forPage($page)->ordered()->get();
    }

    /**
     * @param  iterable<EventBlock>  $blocks  saved blocks
     * @return list<array<string, mixed>>
     */
    public function fromModels(iterable $blocks): array
    {
        $result = [];

        foreach ($blocks as $block) {
            $result[] = [
                'key' => 'b'.$block->id,
                'id' => (int) $block->id,
                'type' => $block->type->value,
                'visible' => $block->is_visible,
                ...$this->values($block, self::BLOCK_TEXTS),
                'image' => $this->imageOf($block),
                'items' => $this->itemsOf($block),
            ];
        }

        return $result;
    }

    /** Changes when anything of the published page changes, but not when it is saved unchanged. */
    public function fingerprint(Collection $live): string
    {
        return sha1(json_encode($this->fromModels($live), JSON_THROW_ON_ERROR));
    }

    /**
     * Checks blocks sent by the browser and returns them in the stored form. Ids, types, photo
     * paths and links are never taken on trust.
     *
     * @param  array<mixed>  $input
     * @param  Collection<int, EventBlock>  $live  the published blocks of this page of this edition
     * @param  list<string>  $images  the photo paths that may be used
     * @param  bool  $complete  true when publishing: required texts must be there, empty new items are left out
     * @return list<array<string, mixed>>
     *
     * @throws DraftInvalid
     */
    public function check(array $input, BlockPage $page, Collection $live, array $images, bool $complete): array
    {
        if (! array_is_list($input) || count($input) > self::MAX_BLOCKS) {
            throw new DraftInvalid(['blocks' => ['Er staan te veel blokken op deze pagina.']]);
        }

        $errors = [];
        $result = [];
        $keys = [];
        $ids = [];
        $types = [];
        $existing = $live->keyBy('id');

        foreach ($input as $index => $raw) {
            $key = is_array($raw) ? ($raw['key'] ?? null) : null;

            if (! $this->isKey($key) || isset($keys[$key])) {
                throw new DraftInvalid(['blocks' => ['De pagina kon niet worden gelezen. Laad de editor opnieuw.']]);
            }

            $keys[$key] = true;
            $type = is_string($raw['type'] ?? null) ? BlockType::tryFrom($raw['type']) : null;

            if ($type === null) {
                $errors["{$key}.type"] = ['Dit soort blok bestaat niet.'];

                continue;
            }

            $id = $raw['id'] ?? null;
            $current = is_int($id) ? $existing->get($id) : null;

            // A block that was deleted comes back through undo as a new one; one of another page is refused.
            if ($id !== null && $current === null && (! is_int($id) || $id < 1 || EventBlock::query()->whereKey($id)->exists())) {
                $errors["{$key}.type"] = ['Dit blok hoort niet bij deze pagina.'];

                continue;
            }

            if ($current !== null && ($current->type !== $type || isset($ids[$current->id]))) {
                $errors["{$key}.type"] = ['Dit blok klopt niet met wat er op de pagina staat. Laad de editor opnieuw.'];

                continue;
            }

            if ($current !== null) {
                $ids[$current->id] = true;
            }

            $fixed = $this->fixed->isFixed($type);
            $visible = $raw['visible'] ?? true;
            $types[$type->value] = ($types[$type->value] ?? 0) + 1;
            // What is published may stay, also when the rules changed since.
            $most = $fixed ? 1 : max(1, $live->where('type', $type)->count());

            $problem = match (true) {
                ! $type->allowedOn($page) && ($current === null || $fixed) => 'Dit blok kan niet op deze pagina.',
                ($type->isSingle() || $fixed) && $types[$type->value] > $most => 'Van dit blok kan er maar een op de pagina staan.',
                ! is_bool($visible) => 'Zichtbaar is aan of uit.',
                $type === BlockType::Hero && ($index !== 0 || ! $visible) => 'De openingsfoto staat altijd bovenaan en blijft zichtbaar.',
                $fixed && ! $visible => 'Dit blok hoort vast bij deze pagina en blijft zichtbaar.',
                default => null,
            };

            if ($problem !== null) {
                $errors["{$key}.type"] = [$problem];
            }

            $texts = $this->texts($raw, $current, self::BLOCK_TEXTS, $type->fields(), "{$key}.", $errors);
            $image = $this->image($raw['image'] ?? null, $current, $type->fields(), $images, "{$key}.", $errors);
            $this->validate($texts, $image, BlockRules::block($type, $complete), BlockRules::messages(), "{$key}.", $errors);

            $result[] = [
                'key' => $key,
                'id' => $current?->id,
                'type' => $type->value,
                'visible' => (bool) $visible,
                ...$texts,
                'image' => $image,
                'items' => $this->items($raw['items'] ?? [], $type, $current, $images, $complete, $key, $errors),
            ];
        }

        foreach ($live as $block) {
            if ($block->type === BlockType::Hero && ! isset($ids[$block->id])) {
                $errors['blocks'] = ['De openingsfoto kun je aanpassen, niet verwijderen.'];
            }
        }

        foreach ($this->fixed->on($page) as $type) {
            if (! isset($types[$type->value])) {
                $errors['blocks'] = ["Het blok \"{$type->label()}\" hoort vast bij deze pagina en kan niet weg."];
            }
        }

        if ($errors !== []) {
            throw new DraftInvalid($errors);
        }

        return $result;
    }

    /**
     * Unsaved models of checked blocks, to render them. "editor_key" is the key of the editor.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return Collection<int, EventBlock>
     */
    public function toModels(array $blocks, Event $event, BlockPage $page): Collection
    {
        return new Collection(array_map(function (array $data, int $index) use ($event, $page): EventBlock {
            $block = (new EventBlock)->forceFill([
                'id' => $data['id'],
                'event_id' => $event->getKey(),
                'page' => $page,
                'type' => $data['type'],
                'position' => $index + 1,
                'is_visible' => $data['visible'],
                ...$this->columns($data, self::BLOCK_TEXTS),
                'editor_key' => $data['key'],
            ]);

            return $block->setRelation('items', new Collection(array_map(
                fn (array $item, int $position) => (new EventBlockItem)->forceFill([
                    'id' => $item['id'],
                    'position' => $position + 1,
                    ...$this->columns($item, self::ITEM_TEXTS),
                    'editor_key' => $item['key'],
                ]),
                $data['items'],
                array_keys($data['items']),
            )));
        }, $blocks, array_keys($blocks)));
    }

    /**
     * @param  list<string>  $images
     * @param  array<string, list<string>>  $errors
     * @return list<array<string, mixed>>
     */
    private function items(mixed $input, BlockType $type, ?EventBlock $block, array $images, bool $complete, string $blockKey, array &$errors): array
    {
        $current = $block?->items->keyBy('id') ?? new Collection;

        // A type without items keeps whatever is stored; the editor cannot change it.
        if ($type->itemFields() === []) {
            return $block === null ? [] : $this->itemsOf($block);
        }

        if (! is_array($input) || ! array_is_list($input) || count($input) > max($type->maxItems(), $current->count())) {
            $errors["{$blockKey}.items.count"] = ["In dit blok passen er hooguit {$type->maxItems()}."];

            return [];
        }

        $result = [];
        $keys = [];
        $ids = [];

        foreach ($input as $raw) {
            $key = is_array($raw) ? ($raw['key'] ?? null) : null;

            if (! $this->isKey($key) || isset($keys[$key])) {
                $errors["{$blockKey}.items.count"] = ['De onderdelen konden niet worden gelezen. Laad de editor opnieuw.'];

                return [];
            }

            $keys[$key] = true;
            $prefix = "{$blockKey}.items.{$key}.";
            $id = $raw['id'] ?? null;
            $item = is_int($id) ? $current->get($id) : null;

            if ($id !== null && $item === null && (! is_int($id) || $id < 1 || EventBlockItem::query()->whereKey($id)->exists())) {
                $errors["{$blockKey}.items.count"] = ['Een onderdeel hoort niet bij dit blok. Laad de editor opnieuw.'];

                continue;
            }

            if ($item !== null && isset($ids[$item->id])) {
                $errors["{$blockKey}.items.count"] = ['Een onderdeel staat er dubbel in. Laad de editor opnieuw.'];

                continue;
            }

            if ($item !== null) {
                $ids[$item->id] = true;
            }

            $texts = $this->texts($raw, $item, self::ITEM_TEXTS, $type->itemFields(), $prefix, $errors);
            $image = $this->image($raw['image'] ?? null, $item, $type->itemFields(), $images, $prefix, $errors);

            // As on the form: an empty new item is left out, and an emptied call to action text goes away.
            $blank = $image === null && array_filter(array_intersect_key($texts, array_flip($type->itemFields())), 'filled') === [];

            if ($complete && $blank && ($item === null || $type === BlockType::CallToAction)) {
                continue;
            }

            $messages = BlockRules::messages() + ['title.required' => 'Vul dit in, of verwijder dit onderdeel.'];
            $this->validate($texts, $image, BlockRules::item($type, complete: $complete), $messages, $prefix, $errors);

            $result[] = ['key' => $key, 'id' => $item?->id, ...$texts, 'image' => $image];
        }

        return $result;
    }

    private function isKey(mixed $key): bool
    {
        // No dots: the key is part of the names of fields and errors.
        return is_string($key) && preg_match('/^[A-Za-z0-9_-]{1,64}\z/', $key) === 1;
    }

    /**
     * The texts of a block or item. Fields the type does not use keep their stored value, and a text
     * that was not changed stays exactly as it is stored.
     *
     * @param  array<string, mixed>  $raw
     * @param  list<string>  $names
     * @param  list<string>  $fields  the fields of the type
     * @param  array<string, list<string>>  $errors
     * @return array<string, ?string>
     */
    private function texts(array $raw, EventBlock|EventBlockItem|null $current, array $names, array $fields, string $prefix, array &$errors): array
    {
        $stored = $current === null ? [] : $this->values($current, $names);
        $texts = [];

        foreach ($names as $name) {
            if (! in_array($name, $fields, true)) {
                $texts[$name] = $stored[$name] ?? null;

                continue;
            }

            $value = $raw[$name] ?? null;

            if ($value !== null && (! is_string($value) || str_contains($value, "\0"))) {
                $errors[$prefix.$name] = ['Dit moet gewone tekst zijn.'];
                $value = null;
            } elseif ($value !== null && $value !== ($stored[$name] ?? null)) {
                $value = str_ends_with($name, '_url') ? trim($value) : $value;
                $value = trim($value) === '' ? null : $value;
            }

            $texts[$name] = $value;
        }

        return $texts;
    }

    /**
     * @param  list<string>  $fields
     * @param  list<string>  $images
     * @param  array<string, list<string>>  $errors
     * @return array{path: string, alt: mixed, focus: mixed}|null
     */
    private function image(mixed $input, EventBlock|EventBlockItem|null $current, array $fields, array $images, string $prefix, array &$errors): ?array
    {
        if (! in_array('image_path', $fields, true)) {
            return $current === null ? null : $this->imageOf($current);
        }

        $path = is_array($input) ? ($input['path'] ?? null) : $input;

        if ($path === null || $path === '') {
            return null;
        }

        // Only an exact, known path: no other file of the server or the web can be named.
        if (! is_array($input) || ! is_string($path) || ! in_array($path, $images, true)) {
            $errors["{$prefix}image"] = ['Deze foto is niet meer beschikbaar. Kies hem opnieuw.'];

            return null;
        }

        return ['path' => $path, 'alt' => $input['alt'] ?? null, 'focus' => $input['focus'] ?? null];
    }

    /**
     * @param  array<string, ?string>  $texts
     * @param  array{path: string, alt: mixed, focus: mixed}|null  $image
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, list<string>>  $errors
     */
    private function validate(array $texts, ?array $image, array $rules, array $messages, string $prefix, array &$errors): void
    {
        $data = $texts + ['image_alt' => $image['alt'] ?? null, 'image_focus' => $image['focus'] ?? null];
        $validator = Validator::make($data, $rules, $messages, BlockRules::attributes());

        foreach ($validator->errors()->messages() as $field => $found) {
            // Everything about the photo is shown at the photo.
            $name = str_starts_with($field, 'image_') ? 'image' : $field;
            $errors[$prefix.$name] ??= [$found[0]];
        }
    }

    /** @return list<array<string, mixed>> */
    private function itemsOf(EventBlock $block): array
    {
        return $block->items->map(fn (EventBlockItem $item) => [
            'key' => 'i'.$item->id,
            'id' => (int) $item->id,
            ...$this->values($item, self::ITEM_TEXTS),
            'image' => $this->imageOf($item),
        ])->values()->all();
    }

    /**
     * @param  list<string>  $names
     * @return array<string, ?string> as stored
     */
    private function values(EventBlock|EventBlockItem $model, array $names): array
    {
        $values = [];

        foreach ($names as $name) {
            $value = $model->getAttributes()[$name] ?? null;
            $values[$name] = $value === null ? null : (string) $value;
        }

        return $values;
    }

    /** @return array{path: string, alt: ?string, focus: ?string}|null */
    private function imageOf(EventBlock|EventBlockItem $model): ?array
    {
        return blank($model->image_path) ? null : [
            'path' => $model->image_path,
            'alt' => $model->image_alt,
            'focus' => $model->image_focus instanceof ImageFocus ? $model->image_focus->value : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data  a checked block or item
     * @param  list<string>  $names
     * @return array<string, mixed> the columns of the model
     */
    private function columns(array $data, array $names): array
    {
        return array_intersect_key($data, array_flip($names)) + [
            'image_path' => $data['image']['path'] ?? null,
            'image_alt' => $data['image']['alt'] ?? null,
            'image_focus' => $data['image']['focus'] ?? null,
        ];
    }
}
