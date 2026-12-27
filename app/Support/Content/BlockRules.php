<?php

namespace App\Support\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Rules\SafeLink;
use Illuminate\Validation\Rule;

/**
 * The rules for the texts and choices of a block and its items, shared by the simple form and the
 * visual editor. Photo files are checked by App\Http\Requests\Panel\Concerns\ValidatesImage.
 *
 * $complete is false for a draft: what is missing may still be typed, what is unsafe is refused.
 */
final class BlockRules
{
    /** @return array<string, list<mixed>> */
    public static function block(BlockType $type, bool $complete = true): array
    {
        $fields = $type->fields();
        $rules = [];

        if (in_array('title', $fields, true)) {
            $rules['title'] = [$complete && $type === BlockType::Hero ? 'required' : 'nullable', 'string', 'max:255'];
        }

        if (in_array('body', $fields, true)) {
            $rules['body'] = ['nullable', 'string', $type === BlockType::LongText ? 'max:30000' : 'max:10000'];
        }

        if (in_array('button_url', $fields, true)) {
            $rules['button_label'] = ['nullable', ...($complete ? ['required_with:button_url'] : []), 'string', 'max:100'];
            $rules['button_url'] = ['nullable', ...($complete ? ['required_with:button_label'] : []), 'bail', 'string', 'max:2048', new SafeLink];
        } elseif (in_array('button_label', $fields, true)) {
            // A form block has a button of its own: a text, no link.
            $rules['button_label'] = ['nullable', 'string', 'max:100'];
        }

        if (in_array('image_path', $fields, true)) {
            $rules += self::photo('');
        }

        return $rules;
    }

    /**
     * @param  string  $prefix  "items.*." on a form with all items, empty for a single item
     * @return array<string, list<mixed>>
     */
    public static function item(BlockType $type, string $prefix = '', bool $complete = true): array
    {
        $fields = $type->itemFields();
        $rules = [];
        $text = ['nullable', 'string', 'max:2000'];

        if (in_array('title', $fields, true)) {
            $required = match (true) {
                ! $complete => [],
                // On the form a row with "Verwijderen" ticked needs nothing.
                $type === BlockType::Facts, $type === BlockType::Steps => [$prefix === '' ? 'required' : "required_without:{$prefix}remove"],
                $type === BlockType::CallToAction => ["required_with:{$prefix}body"],
                default => [],
            };
            $rules["{$prefix}title"] = [...$required, 'nullable', 'string', 'max:255'];
        }

        if (in_array('body', $fields, true)) {
            $rules["{$prefix}body"] = $complete && $type === BlockType::CallToAction ? ["required_with:{$prefix}title", ...$text] : $text;
        }

        if (in_array('icon', $fields, true)) {
            $rules["{$prefix}icon"] = ['nullable', Rule::enum(BlockIcon::class)];
        }

        if (in_array('link_url', $fields, true)) {
            $rules["{$prefix}link_label"] = ['nullable', ...($complete ? ["required_with:{$prefix}link_url"] : []), 'string', 'max:100'];
            $rules["{$prefix}link_url"] = ['nullable', ...($complete ? ["required_with:{$prefix}link_label"] : []), 'bail', 'string', 'max:2048', new SafeLink];
        }

        if (in_array('image_path', $fields, true)) {
            $rules += self::photo($prefix);
        }

        return $rules;
    }

    /** @return array<string, string> */
    public static function messages(string $prefix = ''): array
    {
        return [
            'button_label.required_with' => 'Vul ook een knoptekst in, of haal de link weg.',
            'button_url.required_with' => 'Vul ook een link in, of haal de knoptekst weg.',
            "{$prefix}link_label.required_with" => 'Vul ook een linktekst in, of haal de link weg.',
            "{$prefix}link_url.required_with" => 'Vul ook een link in, of haal de linktekst weg.',
            "{$prefix}title.required_with" => 'Vul ook een kop in, of maak beide velden leeg.',
            "{$prefix}body.required_with" => 'Vul ook een tekst in, of maak beide velden leeg.',
        ];
    }

    /** @return array<string, string> the Dutch names of the fields */
    public static function attributes(string $prefix = ''): array
    {
        return [
            'title' => 'titel',
            'body' => 'tekst',
            'button_label' => 'knoptekst',
            'button_url' => 'knoplink',
            'image_alt' => 'omschrijving van de foto',
            'image_focus' => 'uitsnede van de foto',
            "{$prefix}title" => 'titel',
            "{$prefix}body" => 'tekst',
            "{$prefix}icon" => 'tekening',
            "{$prefix}link_label" => 'linktekst',
            "{$prefix}link_url" => 'link',
            "{$prefix}image_alt" => 'omschrijving van de foto',
            "{$prefix}image_focus" => 'uitsnede van de foto',
        ];
    }

    /** @return array<string, list<mixed>> */
    private static function photo(string $prefix): array
    {
        return [
            "{$prefix}image_alt" => ['nullable', 'string', 'max:255'],
            "{$prefix}image_focus" => ['nullable', Rule::enum(ImageFocus::class)],
        ];
    }
}
