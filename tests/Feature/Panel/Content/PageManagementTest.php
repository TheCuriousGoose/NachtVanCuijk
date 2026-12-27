<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Services\Content\PageBlocks;
use App\Services\Content\PageDrafts;
use App\Services\Images\ImageUploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Panel\PanelTestCase;

/** The list of pages, their preview and the pages of a new or deleted edition. */
class PageManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
    }

    private function edition(array $attributes = []): Event
    {
        $event = Event::factory()->active()->create($attributes);
        app(PageBlocks::class)->createDefaults($event);

        return $event;
    }

    private function block(Event $event, BlockType $type, BlockPage $page = BlockPage::Home): EventBlock
    {
        return $event->blocks()->forPage($page)->where('type', $type->value)->ordered()->firstOrFail();
    }

    /** @return list<string> */
    private function order(Event $event, BlockPage $page = BlockPage::Home): array
    {
        return $event->blocks()->forPage($page)->ordered()->get()->map(fn (EventBlock $block) => $block->type->value)->all();
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('foto.jpg', 1600, 900);
    }

    private function givePhoto(EventBlock $block): string
    {
        $path = app(ImageUploads::class)->store($this->photo(), 'blocks');
        $block->update(['image_path' => $path]);

        return $path;
    }

    private function badge(string $tone, string $text): string
    {
        return '<span class="panel-badge panel-badge--'.$tone.'">'.$text.'</span>';
    }

    public function test_the_pages_screen_lists_every_page_with_its_address_status_and_actions(): void
    {
        $event = $this->edition();

        $this->get(route('panel.events.index'))->assertOk()->assertSee(route('panel.pages.index', $event), false);
        $this->get(route('panel.pages.current'))->assertRedirect(route('panel.pages.index', $event));

        $response = $this->get(route('panel.pages.index', $event))->assertOk()
            ->assertSeeInOrder(array_map(fn (BlockPage $page) => $page->label(), BlockPage::cases()));
        $html = $response->getContent();

        foreach (BlockPage::cases() as $page) {
            $response->assertSee('<span class="pages__address">'.route($page->route(), absolute: false).'</span>', false)
                ->assertSee('href="'.route('panel.editor.show', [$event, $page->value]).'"', false)
                ->assertSee('aria-label="Bewerken: '.$page->label().'"', false);
            // The confirmation only follows a signup, so it can only be previewed.
            $view = $page === BlockPage::Confirmation ? route('panel.pages.preview', [$event, $page->value]) : route($page->route());
            $response->assertSee('href="'.$view.'"', false);
        }

        $this->assertSame(count(BlockPage::cases()), substr_count($html, $this->badge('success', 'Op de website')));
        $this->assertStringNotContainsString('Concept: niet-gepubliceerde wijzigingen', $html);
    }

    public function test_a_page_with_unpublished_changes_says_so(): void
    {
        $event = $this->edition();
        $drafts = app(PageDrafts::class);
        $opened = $drafts->open($event, BlockPage::About);

        // Only opening the editor is no change.
        $this->get(route('panel.pages.index', $event))->assertDontSee('Concept: niet-gepubliceerde wijzigingen');

        $drafts->save($event, BlockPage::About, $opened['revision'], $opened['blocks'], null);

        $html = $this->get(route('panel.pages.index', $event))->getContent();
        $this->assertSame(1, substr_count($html, $this->badge('warning', 'Concept: niet-gepubliceerde wijzigingen')));
        $this->assertSame(count(BlockPage::cases()) - 1, substr_count($html, $this->badge('success', 'Op de website')));
    }

    public function test_an_edition_that_is_not_active_is_not_on_the_website(): void
    {
        $this->edition();
        $next = Event::factory()->create();

        $response = $this->get(route('panel.pages.index', $next))->assertOk()
            ->assertSee($this->badge('neutral', 'Nog niet op de website'), false)
            ->assertDontSee($this->badge('success', 'Op de website'), false);

        foreach (BlockPage::cases() as $page) {
            $response->assertSee('href="'.route('panel.pages.preview', [$next, $page->value]).'"', false);
        }
    }

    public function test_without_an_edition_the_menu_link_says_what_to_do(): void
    {
        $this->get(route('panel.pages.current'))->assertRedirect(route('panel.events.index'))->assertSessionHas('error');
    }

    public function test_guests_cannot_see_the_pages_or_the_preview(): void
    {
        $event = $this->edition();
        auth()->logout();

        $this->get(route('panel.pages.index', $event))->assertRedirect(route('panel.login'));
        $this->get(route('panel.pages.preview', $event))->assertRedirect(route('panel.login'));
    }

    public function test_a_new_edition_copies_the_pages_of_the_latest_one_or_takes_the_standard_content(): void
    {
        $event = $this->edition(['starts_at' => '2027-06-01 17:00', 'ends_at' => '2027-06-02 08:30', 'location_name' => 'Zaal', 'location_address' => 'Straat 1']);
        $this->block($event, BlockType::Hero)->update(['title' => 'Zomer']);
        $photo = $this->givePhoto($this->block($event, BlockType::Hero));

        $this->get(route('panel.events.create'))->assertOk()
            ->assertSee("Pagina's overnemen van")
            ->assertSee('Standaardinhoud')
            ->assertSee('value="Zaal"', false)
            ->assertSee('value="08:30"', false);

        $data = ['starts_at' => '2027-12-20T17:00', 'snack_car_price' => '7,50', 'end_time' => '08:30', 'location_name' => 'Zaal', 'location_address' => 'Straat 1'];
        $this->post(route('panel.events.store'), ['name' => 'Winter', ...$data])->assertSessionHasNoErrors();

        $copy = Event::query()->where('name', 'Winter')->firstOrFail();
        $this->assertSame('2027-12-21 08:30', $copy->ends_at->format('Y-m-d H:i'));
        $this->assertSame(['Zaal', 'Straat 1'], [$copy->location_name, $copy->location_address]);
        $this->assertSame($this->order($event), $this->order($copy));
        $this->assertSame('Zomer', $this->block($copy, BlockType::Hero)->title);

        // Changing and removing the copy leaves the first edition and its photo alone.
        $this->block($copy, BlockType::Hero)->update(['title' => 'Winter', 'image_path' => null]);
        app(PageBlocks::class)->release([$photo]);
        $this->assertSame(['Zomer', $photo], [$this->block($event, BlockType::Hero)->title, $this->block($event, BlockType::Hero)->image_path]);
        $this->delete(route('panel.events.destroy', $copy))->assertSessionHas('success');
        Storage::disk('public')->assertExists(substr($photo, strlen('storage/')));

        $this->post(route('panel.events.store'), ['name' => 'Kaal', 'copy_pages_from' => 'default', ...$data])->assertSessionHasNoErrors();
        $this->assertSame('Nacht van Cuijk', $this->block(Event::query()->where('name', 'Kaal')->firstOrFail(), BlockType::Hero)->title);

        $this->post(route('panel.events.store'), ['name' => 'Weg', 'copy_pages_from' => '999999', ...$data])->assertSessionHasErrors('copy_pages_from');
    }

    public function test_deleting_an_edition_removes_photos_nothing_else_shows(): void
    {
        $event = $this->edition();
        $event->update(['is_active' => false]);
        $photo = $this->givePhoto($this->block($event, BlockType::Hero));

        $this->delete(route('panel.events.destroy', $event))->assertSessionHas('success');

        $this->assertDatabaseMissing('event_blocks', ['event_id' => $event->id]);
        Storage::disk('public')->assertMissing(substr($photo, strlen('storage/')));
    }

    public function test_the_end_time_is_the_first_one_after_the_start(): void
    {
        $event = $this->edition(['starts_at' => '2027-06-01 17:00']);
        $data = ['name' => 'Zomer', 'starts_at' => '2027-06-01T17:00', 'snack_car_price' => '0'];

        $this->put(route('panel.events.update', $event), [...$data, 'end_time' => '23:00'])->assertSessionHasNoErrors();
        $this->assertSame('2027-06-01 23:00', $event->fresh()->ends_at->format('Y-m-d H:i'));

        $this->put(route('panel.events.update', $event), [...$data, 'end_time' => ''])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->ends_at);
        $this->assertSame('7:00', $event->fresh()->formatted_end_time);

        $this->put(route('panel.events.update', $event), [...$data, 'end_time' => 'later'])->assertSessionHasErrors('end_time');
    }

    public function test_the_preview_shows_any_edition_marked_and_unindexed(): void
    {
        $this->edition(['name' => 'Nu']);
        $next = Event::factory()->create(['name' => 'Straks']);
        app(PageBlocks::class)->createDefaults($next);
        $this->block($next, BlockType::Hero)->update(['title' => 'Alvast kijken']);
        $this->block($next, BlockType::TextImage)->update(['title' => 'Verborgen verhaal', 'is_visible' => false]);

        foreach (BlockPage::cases() as $page) {
            $this->get(route('panel.pages.preview', [$next, $page->value]))->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('Voorbeeld van Straks')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }

        $this->get(route('panel.pages.preview', $next))->assertSee('Alvast kijken')->assertDontSee('Verborgen verhaal');
    }
}
