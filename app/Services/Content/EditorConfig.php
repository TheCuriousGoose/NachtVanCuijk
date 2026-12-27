<?php

namespace App\Services\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Models\Event;
use App\Support\Content\EditionText;
use App\Support\Content\FixedBlocks;

/** What the visual editor in the browser needs to know about a page and its blocks. */
class EditorConfig
{
    public function __construct(private readonly FixedBlocks $fixed) {}

    /**
     * @param  array{revision: int, hasDraft: bool, liveChanged: bool, blocks: list<array<string, mixed>>}  $draft
     * @return array<string, mixed>
     */
    public function for(Event $event, BlockPage $page, array $draft): array
    {
        return [
            'revision' => $draft['revision'],
            'hasDraft' => $draft['hasDraft'],
            'liveChanged' => $draft['liveChanged'],
            'isActive' => (bool) $event->is_active,
            'urls' => $this->urls($event, $page),
            'types' => array_map(fn (BlockType $type) => $this->type($type, $event, $page), BlockType::cases()),
            'placeholders' => $this->placeholders($event),
            'icons' => array_map(fn (BlockIcon $icon) => [
                'value' => $icon->value,
                'label' => $icon->label(),
                'url' => $icon->url(),
                'group' => $icon->group(),
            ], BlockIcon::cases()),
            'focus' => array_map(fn (ImageFocus $focus) => [
                'value' => $focus->value,
                'label' => $focus->label(),
                'position' => $focus->objectPosition(),
            ], ImageFocus::cases()),
            // Offered next to link fields; any safe link may be typed.
            'linkSuggestions' => BlockPage::linkPaths(),
            'blocks' => $this->blocks($draft['blocks']),
        ];
    }

    /**
     * The blocks with what the browser shows but is never trusted with when it comes back.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public function blocks(array $blocks): array
    {
        $image = fn (?array $image) => $image === null ? null
            : ['path' => $image['path'], 'url' => asset($image['path']), 'alt' => $image['alt'], 'focus' => $image['focus']];

        return array_map(fn (array $block) => [
            ...$block,
            'fixed' => $this->fixed->isFixed(BlockType::from($block['type'])),
            'image' => $image($block['image']),
            'items' => array_map(fn (array $item) => [...$item, 'image' => $image($item['image'])], $block['items']),
        ], $blocks);
    }

    /** @return array<string, mixed> */
    private function urls(Event $event, BlockPage $page): array
    {
        $pages = [];

        foreach (BlockPage::cases() as $other) {
            $pages[$other->value] = route('panel.editor.show', [$event, $other->value]);
        }

        return [
            'document' => route('panel.editor.document', [$event, $page->value]),
            'draft' => route('panel.editor.draft', [$event, $page->value]),
            'render' => route('panel.editor.render', [$event, $page->value]),
            'photos' => route('panel.editor.photos', [$event, $page->value]),
            'publish' => route('panel.editor.publish', [$event, $page->value]),
            'preview' => route('panel.pages.preview', [$event, $page->value, 'concept' => 1]),
            'pages' => $pages,
            'simple' => route('panel.pages.index', [$event, $page->value]),
        ];
    }

    /** @return array<string, mixed> */
    private function type(BlockType $type, Event $event, BlockPage $page): array
    {
        $fixed = $this->fixed->isFixed($type);

        return [
            'type' => $type->value,
            'label' => $type->label(),
            'description' => $type->description(),
            'max' => $type->isSingle() || $fixed ? 1 : DraftBlocks::MAX_BLOCKS,
            'allowed' => $type->allowedOn($page),
            'fixed' => $fixed,
            'fields' => $type->fields(),
            'itemFields' => $type->itemFields(),
            'maxItems' => $type->maxItems(),
            'source' => $this->source($type, $event),
        ];
    }

    /** @return array{text: string, links: list<array{label: string, url: string}>}|null where the content of a data block comes from */
    private function source(BlockType $type, Event $event): ?array
    {
        $link = fn (string $label, string $route, mixed $parameters = []) => ['label' => $label, 'url' => route($route, $parameters)];

        return match ($type) {
            BlockType::Competitions, BlockType::CompetitionForm => ['text' => 'De games komen uit deze editie.', 'links' => [
                $link('Games aanvinken bij de editie', 'panel.events.edit', $event),
                $link('Games beheren', 'panel.games.index'),
            ]],
            BlockType::Places => ['text' => 'De vrije plekken worden geteld uit de klaslokalen en aanmeldingen. Alleen zichtbaar als de inschrijving open is.', 'links' => [
                $link('Klaslokalen beheren', 'panel.classrooms.index'),
            ]],
            BlockType::Sponsors => ['text' => "De logo's komen uit de lijst met sponsors.", 'links' => [$link('Sponsors beheren', 'panel.sponsors.index')]],
            BlockType::Timeline => ['text' => 'De momenten komen uit de tijdlijn.', 'links' => [$link('Tijdlijn beheren', 'panel.timeline.index')]],
            BlockType::ContactForm => ['text' => 'Bezoekers vullen naam, e-mailadres en bericht in. Verberg of verwijder je dit blok, dan kan niemand meer iets sturen.', 'links' => [
                $link('Binnengekomen berichten', 'panel.messages.index'),
            ]],
            BlockType::SignupForm => ['text' => 'De datum, de frietkarprijs en of de inschrijving open is komen uit de editie, de plekken uit de klaslokalen.', 'links' => [
                $link('Editie aanpassen', 'panel.events.edit', $event),
                $link('Klaslokalen beheren', 'panel.classrooms.index'),
            ]],
            BlockType::ConfirmationSummary => ['text' => 'Hier ziet iemand na het inschrijven de datum, de eigen naam en de plek. In de editor staat een voorbeeld.', 'links' => []],
            default => null,
        };
    }

    /** @return list<array{token: string, value: string, label: string}> */
    private function placeholders(Event $event): array
    {
        $placeholders = [];

        // Whatever EditionText fills in; the list grows there, not here.
        foreach (EditionText::values($event) as $token => $value) {
            $placeholders[] = ['token' => $token, 'value' => $value, 'label' => EditionText::PLACEHOLDERS[$token] ?? $token];
        }

        return $placeholders;
    }
}
