<?php

namespace App\Services\Content;

use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventPageDraft;
use App\Models\HiddenEventPage;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageRedirect;
use App\Services\Cache\PublicContentCache;
use App\Services\Events\CurrentEventService;
use App\Services\Settings\SiteMenu;
use App\Services\Settings\SiteSettings;
use App\Support\Content\EventPlaceholders;
use App\Support\Content\PageSlugGenerator;
use App\Support\Content\SitePage;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Scoped]
class PageService
{
    private const ALWAYS_SHOWN = [StandardPage::Home, StandardPage::Signup, StandardPage::Confirmation, StandardPage::Terms];

    private const DEFAULT_DESCRIPTIONS = [
        'home' => 'Nacht van Cuijk: het game-evenement van leerlingen van Koning Willem 1 College in Cuijk, sinds 2009.',
        'about' => 'Wie de Nacht van Cuijk organiseert en hoe het evenement begon.',
        'make-a-wish' => 'De Nacht van Cuijk haalt geld op voor Make-A-Wish.',
        'contact' => 'Stel je vraag aan de organisatie van de Nacht van Cuijk.',
        'signup' => 'Schrijf je in voor de Nacht van Cuijk van {datum}.',
        'confirmation' => 'Je inschrijving voor de Nacht van Cuijk.',
        'competitions' => 'Meld je aan voor de competities van de Nacht van Cuijk.',
        'terms' => 'De algemene voorwaarden van de Nacht van Cuijk.',
    ];

    /** @var Collection<string, Page>|null */
    private ?Collection $records = null;

    /** @var array<int, array{hidden: list<string>, filled: list<string>}> */
    private array $byEvent = [];

    public function __construct(
        private readonly CurrentEventService $currentEvent,
        private readonly BlockService $blocks,
        private readonly PageLinkRewriter $links,
        private readonly SiteMenu $menu,
        private readonly SiteSettings $settings,
        private readonly PublicContentCache $content,
    ) {}

    public function find(string $key): ?SitePage
    {
        if ($standard = StandardPage::tryFrom($key)) {
            return $standard;
        }

        $page = $this->records()->get($key);

        return $page === null || $page->isTrashed() ? null : $page;
    }

    public function findOrFail(string $key): SitePage
    {
        return $this->find($key) ?? abort(404);
    }

    /** @return list<SitePage> */
    public function all(): array
    {
        return [...StandardPage::cases(), ...$this->customPages()->all()];
    }

    /** @return Collection<int, Page> */
    public function customPages(): Collection
    {
        return $this->records()
            ->filter(fn (Page $page) => StandardPage::tryFrom($page->key()) === null && ! $page->isTrashed())
            ->sortBy(fn (Page $page) => mb_strtolower($page->label()))
            ->values();
    }

    /** @return Collection<int, Page> */
    public function trashed(): Collection
    {
        return $this->records()->filter(fn (Page $page) => $page->isTrashed())->sortByDesc('trashed_at')->values();
    }

    /** @return list<SitePage> */
    public function linkable(): array
    {
        return [...StandardPage::linkable(), ...$this->customPages()->all()];
    }

    public function findByPath(string $path): ?SitePage
    {
        $path = '/'.trim($path, '/');

        foreach (StandardPage::cases() as $page) {
            if ($page->path() === $path) {
                return $page;
            }
        }

        return $this->customPages()->first(fn (Page $page) => $page->path() === $path);
    }

    public function record(SitePage $page): Page
    {
        return $page instanceof Page
            ? $page
            : $this->records()->get($page->key()) ?? new Page(['key' => $page->key(), 'slug' => ltrim($page->path(), '/')]);
    }

    public function label(SitePage $page): string
    {
        return $this->record($page)->title ?: $page->label();
    }

    public function title(SitePage $page): ?string
    {
        if (! $page instanceof StandardPage) {
            return $this->label($page);
        }

        return $this->record($page)->title ?: $page->title();
    }

    public function description(SitePage $page, ?Event $event): ?string
    {
        $text = $this->record($page)->description ?: (self::DEFAULT_DESCRIPTIONS[$page->key()] ?? null);

        return $text === null ? null : EventPlaceholders::plain($text, $event);
    }

    public function canHide(SitePage $page): bool
    {
        return ! in_array($page, self::ALWAYS_SHOWN, true);
    }

    public function isHidden(SitePage $page, ?Event $event): bool
    {
        return $event !== null && $this->canHide($page) && in_array($page->key(), $this->stateFor($event)['hidden'], true);
    }

    public function hasContent(SitePage $page, Event $event): bool
    {
        return in_array($page->key(), $this->stateFor($event)['filled'], true);
    }

    public function isAvailable(SitePage $page, ?Event $event): bool
    {
        if ($page instanceof Page && $page->isTrashed()) {
            return false;
        }

        if ($event === null) {
            return $page instanceof StandardPage;
        }

        return ! $this->isHidden($page, $event) && ($page instanceof StandardPage || $this->hasContent($page, $event));
    }

    public function isOnWebsite(SitePage $page): bool
    {
        // A page must not lose its menu when the database cannot be read.
        return $this->isAvailable($page, rescue(fn () => $this->currentEvent->active(), report: false));
    }

    public function forget(): void
    {
        $this->records = null;
        $this->byEvent = [];
    }

    public function create(string $title, ?string $slug, ?int $userId): Page
    {
        return DB::transaction(function () use ($title, $slug, $userId): Page {
            $slug = $slug ?: PageSlugGenerator::from($title);
            $this->removeRedirect($slug);

            return Page::create([
                'key' => 'p-'.Str::lower((string) Str::ulid()),
                'title' => $title,
                'slug' => $slug,
                'updated_by' => $userId,
            ]);
        });
    }

    public function duplicate(Page $page, ?int $userId): Page
    {
        $copy = $this->create(Str::limit($page->label(), 90, '').' (kopie)', null, $userId);
        $copy->update(['description' => $page->description]);

        return $copy;
    }

    /** @param array{title: string, description: ?string, slug?: ?string} $attributes */
    public function update(SitePage $page, array $attributes, ?int $userId): void
    {
        DB::transaction(function () use ($page, $attributes, $userId): void {
            $record = $this->record($page);
            $old = (string) $record->getAttributeValue('slug');
            $title = $attributes['title'];
            $record->fill([
                'title' => $page instanceof StandardPage && $title === $page->label() ? null : $title,
                'description' => $attributes['description'],
                'updated_by' => $userId,
            ]);

            if (! $page instanceof StandardPage && filled($attributes['slug'] ?? null)) {
                $record->setAttribute('slug', $attributes['slug']);
            }

            $new = (string) $record->getAttributeValue('slug');
            $record->save();

            if ($new === $old) {
                return;
            }

            $this->removeRedirect($new);
            PageRedirect::query()->updateOrCreate(['old_slug' => $old], ['page_id' => $record->getKey()]);
            $this->links->rewrite('/'.$old, '/'.$new);
        });
    }

    public function setHidden(Event $event, SitePage $page, bool $hidden): void
    {
        $where = ['event_id' => $event->getKey(), 'page' => $page->key()];

        if ($hidden && $this->canHide($page)) {
            HiddenEventPage::query()->firstOrCreate($where);
        } else {
            HiddenEventPage::query()->where($where)->delete();
        }

        $this->forget();
        $this->content->flush();
    }

    public function trash(Page $page, ?int $userId): void
    {
        $page->update([
            'restore_slug' => $page->getAttributeValue('slug'),
            'slug' => '~'.$page->key(),
            'trashed_at' => now(),
            'updated_by' => $userId,
        ]);
    }

    public function restore(Page $page, ?int $userId): string
    {
        return DB::transaction(function () use ($page, $userId): string {
            $old = (string) $page->restore_slug;
            $slug = PageSlugGenerator::problem($old, $page) === null ? $old : PageSlugGenerator::from($old, $page);
            $this->removeRedirect($slug);
            $page->update(['slug' => $slug, 'restore_slug' => null, 'trashed_at' => null, 'updated_by' => $userId]);

            return $slug;
        });
    }

    /** @return array{blocks: int, photos: int, links: int} */
    public function usage(Page $page): array
    {
        $published = EventBlock::query()->where('page', $page->key())->get(['event_id']);
        // A page that was never published has its blocks in the drafts only.
        $drafted = EventPageDraft::query()->where('page', $page->key())->whereNotIn('event_id', $published->pluck('event_id'))->get()
            ->sum(fn (EventPageDraft $draft) => count($draft->blocks() ?? []));

        return [
            'blocks' => $published->count() + $drafted,
            'photos' => count($this->images($page)),
            'links' => $this->menuItems($page)->count(),
        ];
    }

    public function delete(Page $page): void
    {
        DB::transaction(function () use ($page): void {
            $images = $this->images($page);

            EventBlock::query()->where('page', $page->key())->delete();
            EventPageDraft::query()->where('page', $page->key())->delete();
            HiddenEventPage::query()->where('page', $page->key())->delete();

            foreach ($this->menuItems($page)->get() as $item) {
                $this->menu->delete($item);
            }

            if (in_array($this->settings->get('header_button_link'), $this->links($page), true)) {
                $this->settings->save(['header_button_enabled' => '0']);
            }

            PageRedirect::query()->where('page_id', $page->getKey())->delete();
            $page->delete();
            $this->content->flush();
            $this->blocks->release($images);
        });
    }

    private function removeRedirect(string $slug): void
    {
        PageRedirect::query()->where('old_slug', $slug)->delete();
    }

    /** @return list<string> */
    private function links(Page $page): array
    {
        $slug = $page->restore_slug ?? $page->getAttributeValue('slug');

        return ['page:'.$page->key(), '/'.$slug];
    }

    /** @return Builder<MenuItem> */
    private function menuItems(Page $page): Builder
    {
        return MenuItem::query()->whereIn('link', $this->links($page));
    }

    /** @return list<string> */
    private function images(Page $page): array
    {
        return EventBlock::query()->with('items')->where('page', $page->key())->get()
            ->flatMap(fn (EventBlock $block) => $block->imagePaths())
            ->merge(EventPageDraft::query()->where('page', $page->key())->get()->flatMap(fn (EventPageDraft $draft) => $draft->images()))
            ->unique()->values()->all();
    }

    /** @return Collection<string, Page> */
    private function records(): Collection
    {
        return $this->records ??= rescue(
            fn () => $this->content->models('pages', Page::query())->toBase()->keyBy(fn (Page $page) => $page->key()),
            fn () => new Collection,
        );
    }

    /** @return array{hidden: list<string>, filled: list<string>} */
    private function stateFor(Event $event): array
    {
        return $this->byEvent[$event->getKey()] ??= rescue(fn () => $this->content->remember("page-states.{$event->getKey()}", fn () => [
            'hidden' => HiddenEventPage::query()->where('event_id', $event->getKey())->pluck('page')->all(),
            'filled' => EventBlock::query()->where('event_id', $event->getKey())->visible()->distinct()->toBase()->pluck('page')->all(),
        ]), ['hidden' => [], 'filled' => []]);
    }
}
