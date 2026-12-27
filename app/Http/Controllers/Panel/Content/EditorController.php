<?php

namespace App\Http\Controllers\Panel\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Enums\SitePage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Content\EditorBlocksRequest;
use App\Http\Requests\Panel\Content\EditorPhotoRequest;
use App\Http\Requests\Panel\Content\EditorRevisionRequest;
use App\Models\Event;
use App\Services\Content\DraftBlocks;
use App\Services\Content\PageDrafts;
use App\Services\Images\ImageUploads;
use App\Support\Content\EditionText;
use App\Support\Content\FixedBlocks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** The visual editor of one page of an edition. Changes go to a draft until they are published. */
class EditorController extends Controller
{
    /** Offered next to link fields; any safe link may be typed. */
    public function __construct(private PageDrafts $drafts, private FixedBlocks $fixed) {}

    public function show(Event $event, BlockPage $page): Response
    {
        $draft = $this->drafts->open($event, $page);

        return response()
            ->view('panel.content.editor.show', [
                'event' => $event,
                'page' => $page,
                'config' => [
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
                    'linkSuggestions' => SitePage::paths(),
                    'blocks' => $this->present($draft['blocks']),
                ],
            ])
            ->header('Cache-Control', 'no-store, private');
    }

    /** The full page for the frame of the editor. */
    public function document(Event $event, BlockPage $page): Response
    {
        $rendered = $this->drafts->render($event, $page, $this->drafts->current($event, $page));

        return response()
            ->view('components.editor.document', [
                'event' => $event,
                // As the views in resources/views/pages do.
                'title' => $page->title(),
            ] + $rendered)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    public function update(EditorBlocksRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $draft = $this->drafts->save($event, $page, (int) $request->validated('revision'), $request->blocks(), $request->user()->getKey());

        return response()->json(['revision' => $draft->revision, 'savedAt' => $draft->updated_at->toIso8601String()]);
    }

    public function render(EditorBlocksRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $rendered = $this->drafts->render($event, $page, $this->drafts->preview($event, $page, $request->blocks()));

        // An object, also for a page without blocks.
        return response()->json(['html' => (object) $rendered['html']]);
    }

    public function photo(EditorPhotoRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $path = $this->drafts->upload($event, $page, $request->file('photo'));
        [$width, $height] = ImageUploads::sizeFromName($path);

        return response()->json(['path' => $path, 'url' => asset($path), 'width' => $width, 'height' => $height], 201);
    }

    public function publish(EditorRevisionRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $result = $this->drafts->publish($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json([
            'revision' => $result['revision'],
            'blocks' => $this->present($result['blocks']),
            'message' => match (true) {
                ! $result['published'] => 'Er was niets te wijzigen.',
                (bool) $event->is_active => 'De pagina op de website is bijgewerkt.',
                default => 'Opgeslagen. Deze editie staat nog niet op de website.',
            },
        ]);
    }

    public function discard(EditorRevisionRequest $request, Event $event, BlockPage $page): JsonResponse
    {
        $result = $this->drafts->discard($event, $page, (int) $request->validated('revision'), $request->user()->getKey());

        return response()->json(['revision' => $result['revision'], 'blocks' => $this->present($result['blocks'])]);
    }

    /**
     * Adds what the browser shows but is never trusted with when it comes back.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    private function present(array $blocks): array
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
            BlockType::Competitions => ['text' => 'De games komen uit deze editie.', 'links' => [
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
            BlockType::CompetitionForm => ['text' => 'De games komen uit deze editie.', 'links' => [
                $link('Games aanvinken bij de editie', 'panel.events.edit', $event),
                $link('Games beheren', 'panel.games.index'),
            ]],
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
