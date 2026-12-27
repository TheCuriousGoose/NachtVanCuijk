<?php

namespace App\Support\Content;

use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use Illuminate\Support\HtmlString;

/**
 * What the block components add for the visual editor. When off, which is always on the public
 * site, every method gives exactly what the components printed without it.
 */
final readonly class EditorMarkup
{
    private const HINTS = [
        'title' => 'Titel',
        'body' => 'Typ hier tekst',
        'button_label' => 'Knoptekst',
        'link_label' => 'Linktekst',
    ];

    public function __construct(public bool $on, private ?Event $event) {}

    /** @param  array<string, mixed>  $data  the data of a block component */
    public static function from(array $data, ?Event $event): self
    {
        return $data['editor'] ?? new self(false, $event);
    }

    /** Attributes for the outer element of a block. */
    public function block(EventBlock $block): HtmlString
    {
        if (! $this->on) {
            return new HtmlString('');
        }

        return new HtmlString($this->attribute('data-editor-block', $block->editor_key).($block->is_visible ? '' : ' data-editor-hidden'));
    }

    /** Attributes for the outer element of an item. */
    public function item(EventBlockItem $item): HtmlString
    {
        return new HtmlString($this->on ? $this->attribute('data-editor-item', $item->editor_key) : '');
    }

    /** The name of a field of an item, as the editor knows it. */
    public function path(EventBlockItem $item, string $field): string
    {
        return "items.{$item->editor_key}.{$field}";
    }

    /** Attributes for an element whose text is edited in place. */
    public function field(string $name, string $format = 'plain', ?string $hint = null): HtmlString
    {
        if (! $this->on) {
            return new HtmlString('');
        }

        $segments = explode('.', $name);

        return new HtmlString($this->attribute('data-editor-field', $name)
            .$this->attribute('data-editor-format', $format)
            .$this->attribute('data-editor-hint', $hint ?? self::HINTS[end($segments)] ?? 'Typ hier'));
    }

    public function itemField(EventBlockItem $item, string $field, ?string $hint = null): HtmlString
    {
        return $this->field($this->path($item, $field), hint: $hint);
    }

    /** Attribute for a photo that can be replaced. */
    public function photo(string $name): HtmlString
    {
        return new HtmlString($this->on ? $this->attribute('data-editor-image', $name) : '');
    }

    /** A remark that only the editor shows. */
    public function note(bool $show, string $text): HtmlString
    {
        return new HtmlString($this->on && $show ? '<p class="editor-note" data-editor-note>'.e($text).'</p>' : '');
    }

    /**
     * A one line text. In the editor an empty one stays empty (the hint shows the fallback) and
     * the words between braces are marked.
     *
     * @return string|HtmlString print with {{ }}
     */
    public function text(?string $raw, string $fallback = ''): string|HtmlString
    {
        if (! $this->on) {
            $text = EditionText::plain($raw, $this->event);

            return $fallback === '' || filled($text) ? $text : $fallback;
        }

        return new HtmlString(blank($raw) ? '' : strtr(e($raw), $this->tokens()));
    }

    /** Markdown as EditionText::html renders it, with the words between braces marked. */
    public function rich(?string $raw): HtmlString
    {
        if (blank($raw)) {
            return new HtmlString('');
        }

        $html = EditionText::markdown($raw);
        // A link to a setting such as {discord} stays written that way, so saving gives the same text back.
        $html = preg_replace('~href="((?:mailto:)?)%7B(discord|instagram|facebook|email)%7D"~', 'href="$1{$2}"', $html);
        $values = array_map('e', array_diff_key(EditionText::values($this->event), array_flip(EditionText::LINKS)));
        $tokens = $this->tokens();
        // Text and tags apart: a span inside an attribute would break the tag.
        $parts = preg_split('~(<[^>]*>)~', $html, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts as $index => $part) {
            $parts[$index] = strtr($part, $index % 2 === 0 ? $tokens : $values);
        }

        return new HtmlString(trim(implode('', $parts)));
    }

    /** @return array<string, string> the marked element per word between braces */
    private function tokens(): array
    {
        $tokens = [];

        foreach (EditionText::values($this->event) as $token => $value) {
            $tokens[$token] = '<span data-editor-token="'.e($token).'" contenteditable="false">'.e($value).'</span>';
        }

        return $tokens;
    }

    private function attribute(string $name, ?string $value): string
    {
        return ' '.$name.'="'.e($value).'"';
    }
}
