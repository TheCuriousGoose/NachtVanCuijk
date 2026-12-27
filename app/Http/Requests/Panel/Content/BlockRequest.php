<?php

namespace App\Http\Requests\Panel\Content;

use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Http\Requests\Panel\Concerns\ValidatesImage;
use App\Models\EventBlock;
use App\Support\Content\BlockRules;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The form of one block. Its items are rows under "items"; a row without id is a new one, and a
 * new row in which nothing was filled in is left out. "new_photos" adds several photos at once.
 */
class BlockRequest extends FormRequest
{
    use ValidatesImage;

    /** PHP accepts 20 files in one request by default (max_file_uploads). */
    public const MAX_NEW_PHOTOS = 20;

    private const TYPED_FIELDS = ['title', 'body', 'icon', 'image_alt', 'link_label', 'link_url'];

    public function authorize(): bool
    {
        return true;
    }

    public function eventBlock(): EventBlock
    {
        return $this->route('block');
    }

    protected function prepareForValidation(): void
    {
        $rows = $this->input('items', []);

        if (! is_array($rows)) {
            return;
        }

        // A row with only a file has no input, so look at both.
        $files = $this->file('items', []);
        $kept = [];

        foreach (array_keys($rows + (is_array($files) ? $files : [])) as $key) {
            $row = is_array($rows[$key] ?? null) ? $rows[$key] : [];
            $id = $row['id'] ?? null;
            $blank = ! isset($files[$key]['image'])
                && collect(self::TYPED_FIELDS)->every(fn (string $field) => blank($row[$field] ?? null));

            if (filled($row['remove'] ?? null) || ($blank && filled($id) && $this->eventBlock()->type === BlockType::CallToAction)) {
                // A row that goes away is not checked.
                $kept[$key] = ['id' => $id, 'remove' => '1'];
            } elseif (! $blank || filled($id)) {
                $kept[$key] = $row;
            }
        }

        $this->merge(['items' => $kept]);
    }

    /** @return array<string, array<int, mixed>> The texts and choices are shared with the visual editor. */
    public function rules(): array
    {
        $type = $this->eventBlock()->type;
        $rules = [
            'action' => ['nullable', 'string', 'regex:/^(save|stay|(up|down):\d{1,18})$/'],
            ...BlockRules::block($type),
        ];

        if (in_array('image_path', $type->fields(), true)) {
            $rules += $this->fileRules('');
        }

        return $rules + $this->itemRules($type);
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $block = $this->eventBlock();
            $rows = collect((array) $this->input('items', []));
            $current = $block->items()->pluck('id');
            $removed = $rows->filter(fn ($row) => ! empty($row['remove']) && $current->contains((int) ($row['id'] ?? 0)))->count();
            $added = $rows->filter(fn ($row) => empty($row['remove']) && blank($row['id'] ?? null))->count()
                + count((array) $this->file('new_photos', []));

            if ($added > 0 && $current->count() - $removed + $added > $block->type->maxItems()) {
                $validator->errors()->add('items', "In dit blok passen er hooguit {$block->type->maxItems()}. Er is niets toegevoegd.");
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...BlockRules::messages('items.*.'),
            ...$this->imageMessages('image'),
            ...$this->imageMessages('items.*.image'),
            ...$this->imageMessages('new_photos.*'),
            'new_photos.max' => 'Kies hooguit '.self::MAX_NEW_PHOTOS.' foto\'s tegelijk.',
            'items.*.title.required_without' => 'Vul dit in, of vink "Verwijderen" aan.',
            'items.*.id.exists' => 'Dit onderdeel bestaat niet meer. Laad de pagina opnieuw.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return BlockRules::attributes('items.*.');
    }

    /** @return array<string, mixed> The columns of the block, without the image file itself. */
    public function blockAttributes(): array
    {
        return $this->safe()->only(array_diff($this->eventBlock()->type->fields(), ['image_path']));
    }

    /**
     * @return list<array{id: ?int, remove: bool, attributes: array<string, mixed>, image: ?UploadedFile, remove_image: bool, field: string}>
     */
    public function itemRows(): array
    {
        $type = $this->eventBlock()->type;
        $columns = array_flip(array_diff($type->itemFields(), ['image_path']));
        $rows = [];

        foreach ((array) $this->validated('items', []) as $key => $row) {
            $rows[] = [
                'id' => filled($row['id'] ?? null) ? (int) $row['id'] : null,
                'remove' => ! empty($row['remove']),
                'attributes' => array_intersect_key($row, $columns),
                'image' => $this->file("items.{$key}.image"),
                'remove_image' => ! empty($row['remove_image']),
                'field' => "items.{$key}.image",
            ];
        }

        foreach ($type === BlockType::Photos ? (array) $this->file('new_photos', []) : [] as $index => $photo) {
            $rows[] = [
                'id' => null,
                'remove' => false,
                'attributes' => ['image_focus' => ImageFocus::Center->value],
                'image' => $photo,
                'remove_image' => false,
                'field' => "new_photos.{$index}",
            ];
        }

        return $rows;
    }

    /** @return array{int, int}|null the item to move and -1 (up) or 1 (down) */
    public function itemMove(): ?array
    {
        return preg_match('/^(up|down):(\d+)$/', (string) $this->validated('action'), $match) === 1
            ? [(int) $match[2], $match[1] === 'up' ? -1 : 1]
            : null;
    }

    /** @return array<string, array<int, mixed>> the upload itself; the form can also take a photo away */
    private function fileRules(string $prefix): array
    {
        return [
            "{$prefix}image" => $this->imageRules(false),
            "{$prefix}remove_image" => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private function itemRules(BlockType $type): array
    {
        $fields = $type->itemFields();

        if ($fields === []) {
            return [];
        }

        $rules = [
            'items' => ['array', 'max:40'],
            'items.*.id' => ['nullable', 'bail', 'integer', 'distinct', Rule::exists('event_block_items', 'id')->where('event_block_id', $this->eventBlock()->getKey())],
            'items.*.remove' => ['nullable', 'boolean'],
            ...BlockRules::item($type, 'items.*.'),
        ];

        if (in_array('image_path', $fields, true)) {
            $rules += $this->fileRules('items.*.');
        }

        if ($type === BlockType::Photos) {
            $rules['new_photos'] = ['array', 'max:'.self::MAX_NEW_PHOTOS];
            $rules['new_photos.*'] = $this->imageRules(true);
        }

        return $rules;
    }
}
