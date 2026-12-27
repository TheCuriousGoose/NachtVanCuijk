<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Services\Content\PageBlocks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Panel\PanelTestCase;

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

    private function save(EventBlock $block, array $data)
    {
        return $this->put(route('panel.blocks.update', [$block->event_id, $block]), $data);
    }

    /** What the form of a block posts when nothing is changed. */
    private function itemRows(EventBlock $block): array
    {
        return $block->items()->get()->map(fn (EventBlockItem $item) => [
            'id' => (string) $item->id,
            'title' => $item->title,
            'body' => $item->body,
            'icon' => $item->icon?->value,
        ])->all();
    }

    private function photo(string $name = 'foto.jpg', int $width = 1600, int $height = 900): UploadedFile
    {
        return UploadedFile::fake()->image($name, $width, $height);
    }

    public function test_the_block_list_shows_every_page_with_its_blocks_in_order(): void
    {
        $event = $this->edition();

        $this->get(route('panel.events.index'))->assertOk()->assertSee(route('panel.pages.index', $event), false);
        $this->get(route('panel.pages.current'))->assertRedirect(route('panel.pages.index', $event));

        $this->get(route('panel.pages.index', $event))->assertOk()
            ->assertSeeInOrder(['Home', 'Over ons', 'Make-A-Wish'])
            ->assertSeeInOrder([BlockType::Hero->label(), BlockType::Facts->label(), BlockType::Competitions->label(), BlockType::Sponsors->label()])
            ->assertSee('Zichtbaar')
            ->assertSee('Blok toevoegen')
            ->assertSee(BlockType::Steps->description());

        $this->get(route('panel.pages.index', [$event, 'about']))->assertOk()->assertSee(BlockType::Timeline->label());
        $this->get(route('panel.pages.index', [$event, 'make-a-wish']))->assertOk()->assertSee('Make-A-Wish');
        $this->get('/panel/edities/'.$event->id.'/paginas/bestaat-niet')->assertNotFound();
    }

    public function test_without_an_edition_the_menu_link_says_what_to_do(): void
    {
        $this->get(route('panel.pages.current'))->assertRedirect(route('panel.events.index'))->assertSessionHas('error');
    }

    public function test_every_block_form_opens_and_saves_unchanged(): void
    {
        $event = $this->edition();

        foreach ($event->blocks()->with('items')->get() as $block) {
            $this->get(route('panel.blocks.edit', [$event, $block]))->assertOk()->assertSee('{datum}', false);

            $before = $block->fresh()->items->map->only(['title', 'body', 'position', 'image_path'])->all();
            $data = [
                'title' => $block->title,
                'body' => $block->body,
                'button_label' => $block->button_label,
                'button_url' => $block->button_url,
                'image_alt' => $block->image_alt,
                'items' => $block->items->map(fn (EventBlockItem $item) => [
                    'id' => (string) $item->id,
                    'title' => $item->title,
                    'body' => $item->body,
                    'icon' => $item->icon?->value,
                    'image_alt' => $item->image_alt,
                    'link_label' => $item->link_label,
                    'link_url' => $item->link_url,
                ])->all(),
            ];

            $this->save($block, $data)
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('panel.pages.index', [$event, $block->page->value]));

            $this->assertSame($block->title, $block->fresh()->title);
            $this->assertSame($block->image_path, $block->fresh()->image_path);
            $this->assertSame($before, $block->fresh()->items->map->only(['title', 'body', 'position', 'image_path'])->all());
        }
    }

    public function test_blocks_move_hide_copy_and_go_away_without_javascript(): void
    {
        $event = $this->edition();
        $facts = $this->block($event, BlockType::Facts);
        $start = $this->order($event);

        $this->post(route('panel.blocks.move', [$event, $facts]), ['direction' => 'down'])->assertRedirect();
        $this->assertSame(['hero', 'text-image', 'facts'], array_slice($this->order($event), 0, 3));

        $this->post(route('panel.blocks.move', [$event, $facts]), ['direction' => 'up']);
        $this->post(route('panel.blocks.move', [$event, $facts]), ['direction' => 'up']);
        $this->assertSame($start, $this->order($event));

        $this->post(route('panel.blocks.visibility', [$event, $facts]), ['visible' => '0']);
        $this->assertFalse($facts->fresh()->is_visible);
        $this->get(route('panel.pages.index', $event))->assertSee('Verborgen');
        $this->post(route('panel.blocks.visibility', [$event, $facts]), ['visible' => '1']);
        $this->assertTrue($facts->fresh()->is_visible);

        $this->post(route('panel.blocks.duplicate', [$event, $facts]))->assertSessionHas('success');
        $this->assertSame(['hero', 'facts', 'facts'], array_slice($this->order($event), 0, 3));

        $this->delete(route('panel.blocks.destroy', [$event, $facts]))->assertSessionHas('success');
        $this->assertModelMissing($facts);
        $this->assertSame(
            range(1, count($start)),
            $event->blocks()->forPage(BlockPage::Home)->ordered()->pluck('position')->map(fn ($position) => (int) $position)->all(),
        );
    }

    public function test_the_hero_stays_first_and_visible(): void
    {
        $event = $this->edition();
        $hero = $this->block($event, BlockType::Hero);

        $this->delete(route('panel.blocks.destroy', [$event, $hero]))->assertSessionHas('error');
        $this->post(route('panel.blocks.visibility', [$event, $hero]), ['visible' => '0'])->assertSessionHas('error');
        $this->post(route('panel.blocks.duplicate', [$event, $hero]))->assertSessionHas('error');
        $this->post(route('panel.blocks.move', [$event, $hero]), ['direction' => 'down']);

        $this->assertTrue($hero->fresh()->is_visible);
        $this->assertSame('hero', $this->order($event)[0]);
    }

    public function test_a_block_is_added_and_single_ones_only_once(): void
    {
        $event = $this->edition();
        $count = $event->blocks()->count();

        $this->post(route('panel.pages.store', [$event, 'home']), ['type' => 'steps'])->assertSessionHas('success');
        $this->assertSame($count + 1, $event->blocks()->count());
        $this->assertSame('steps', last($this->order($event)));

        $this->post(route('panel.pages.store', [$event, 'home']), ['type' => 'sponsors'])->assertSessionHas('error');
        $this->post(route('panel.pages.store', [$event, 'home']), ['type' => 'timeline'])->assertSessionHas('error');
        $this->post(route('panel.pages.store', [$event, 'home']), ['type' => 'onzin'])->assertSessionHasErrors('type');
        $this->assertSame($count + 1, $event->blocks()->count());
    }

    public function test_a_block_of_another_edition_is_not_found(): void
    {
        $event = $this->edition();
        $other = Event::factory()->create();
        $facts = $this->block($event, BlockType::Facts);

        $this->get(route('panel.blocks.edit', [$other, $facts]))->assertNotFound();
        $this->put(route('panel.blocks.update', [$other, $facts]), ['title' => 'x'])->assertNotFound();
        $this->post(route('panel.blocks.move', [$other, $facts]), ['direction' => 'down'])->assertNotFound();
        $this->post(route('panel.blocks.visibility', [$other, $facts]), ['visible' => '0'])->assertNotFound();
        $this->post(route('panel.blocks.duplicate', [$other, $facts]))->assertNotFound();
        $this->delete(route('panel.blocks.destroy', [$other, $facts]))->assertNotFound();
        $this->assertTrue($facts->fresh()->is_visible);
    }

    public function test_guests_cannot_see_the_preview_or_change_blocks(): void
    {
        $event = $this->edition();
        $facts = $this->block($event, BlockType::Facts);
        auth()->logout();

        $this->get(route('panel.pages.preview', $event))->assertRedirect(route('panel.login'));
        $this->get(route('panel.blocks.edit', [$event, $facts]))->assertRedirect(route('panel.login'));
        $this->delete(route('panel.blocks.destroy', [$event, $facts]))->assertRedirect(route('panel.login'));
        $this->assertModelExists($facts);
    }

    public function test_text_is_changed_and_unsafe_links_are_refused(): void
    {
        $event = $this->edition();
        $hero = $this->block($event, BlockType::Hero);

        $this->save($hero, ['title' => 'Kom gamen', 'body' => 'Op {datum}', 'button_label' => 'Ga', 'button_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('button_url');
        $this->save($hero, ['title' => 'Kom gamen', 'button_label' => '', 'button_url' => '/inschrijven'])
            ->assertSessionHasErrors('button_label');
        $this->save($hero, ['title' => ''])->assertSessionHasErrors('title');
        $this->assertNotSame('Kom gamen', $hero->fresh()->title);

        $this->save($hero, ['title' => 'Kom gamen', 'body' => 'Op {datum}', 'button_label' => 'Ga', 'button_url' => '/inschrijven', 'type' => 'sponsors', 'position' => 9, 'event_id' => 999])
            ->assertSessionHasNoErrors();

        $hero->refresh();
        $this->assertSame(['Kom gamen', 'Op {datum}', 'Ga', '/inschrijven'], [$hero->title, $hero->body, $hero->button_label, $hero->button_url]);
        $this->assertSame([BlockType::Hero, 1, $event->id], [$hero->type, (int) $hero->position, (int) $hero->event_id]);
    }

    public function test_items_are_added_ordered_and_removed_on_the_form(): void
    {
        $event = $this->edition();
        $steps = $this->block($event, BlockType::Steps);
        $titles = fn () => $steps->items()->pluck('title')->all();
        $original = $titles();

        // The empty row at the end adds nothing.
        $rows = $this->itemRows($steps);
        $blank = ['title' => '', 'body' => '', 'icon' => ''];
        $this->save($steps, ['title' => 'Zo gaat het', 'items' => [...$rows, $blank]])->assertSessionHasNoErrors();
        $this->assertSame($original, $titles());

        $this->save($steps, ['items' => [...$rows, ['title' => 'Nieuw', 'body' => 'Tekst', 'icon' => 'muis']], 'action' => 'stay'])
            ->assertRedirect(route('panel.blocks.edit', [$event, $steps]).'#onderdelen');
        $this->assertSame([...$original, 'Nieuw'], $titles());

        $rows = $this->itemRows($steps);
        $last = $steps->items()->get()->last();
        $this->save($steps, ['items' => $rows, 'action' => 'up:'.$last->id])->assertRedirect();
        $this->assertSame('Nieuw', $titles()[count($original) - 1]);

        $rows = $this->itemRows($steps);
        $rows[0] = ['id' => $rows[0]['id'], 'remove' => '1', 'title' => ''];
        $this->save($steps, ['items' => $rows])->assertSessionHasNoErrors();
        $this->assertNotContains($original[0], $titles());
        $this->assertSame(range(1, count($original)), $steps->items()->pluck('position')->map(fn ($position) => (int) $position)->all());

        // An emptied item is a mistake, not a removal.
        $rows = $this->itemRows($steps);
        $rows[0]['title'] = '';
        $this->save($steps, ['items' => $rows])->assertSessionHasErrors('items.0.title');
        $this->followingRedirects();
        $this->from(route('panel.blocks.edit', [$event, $steps]))->save($steps, ['items' => $rows])
            ->assertOk()->assertSee('Er is niets opgeslagen.');
    }

    public function test_an_item_of_another_block_cannot_be_changed_and_there_is_a_maximum(): void
    {
        $event = $this->edition();
        $facts = $this->block($event, BlockType::Facts);
        $foreign = $this->block($event, BlockType::Steps)->items()->firstOrFail();

        $this->save($facts, ['items' => [['id' => (string) $foreign->id, 'title' => 'Gekaapt']]])
            ->assertSessionHasErrors('items.0.id');
        $this->assertNotSame('Gekaapt', $foreign->fresh()->title);

        $rows = array_map(fn (int $number) => ['title' => "Weetje {$number}"], range(1, BlockType::Facts->maxItems()));
        $this->save($facts, ['items' => $rows])->assertSessionHasErrors('items');
        $this->assertSame(4, $facts->items()->count());
    }

    public function test_the_call_to_action_has_one_optional_second_text(): void
    {
        $event = $this->edition();
        $block = $this->block($event, BlockType::CallToAction);
        $id = (string) $block->items()->firstOrFail()->id;

        $this->save($block, ['title' => 'Kom', 'items' => [['id' => $id, 'title' => '', 'body' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(0, $block->items()->count());

        $this->save($block, ['title' => 'Kom', 'items' => [['title' => 'Snel', 'body' => '']]])->assertSessionHasErrors('items.0.body');
        $this->save($block, ['title' => 'Kom', 'items' => [['title' => 'Snel', 'body' => 'Bijna vol']]])->assertSessionHasNoErrors();
        $this->assertSame('Bijna vol', $block->items()->firstOrFail()->body);
    }

    public function test_the_hero_photo_is_replaced_and_the_focus_point_set(): void
    {
        $event = $this->edition();
        $hero = $this->block($event, BlockType::Hero);

        $this->save($hero, ['title' => 'Nacht', 'image' => $this->photo(), 'image_alt' => 'Gamers', 'image_focus' => 'top-left'])
            ->assertSessionHasNoErrors();

        $path = $hero->fresh()->image_path;
        $this->assertMatchesRegularExpression('~^storage/blocks/\w{32}-1600x900\.webp$~', $path);
        $this->assertSame('0% 0%', $hero->fresh()->image()->objectPosition);
        $this->get(route('panel.blocks.edit', [$event, $hero]))->assertSee(basename($path))->assertSee('Welk deel moet in beeld blijven?');

        $this->save($hero, ['title' => 'Nacht', 'image' => $this->photo('nieuw.jpg', 800, 600)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing(substr($path, strlen('storage/')));
        Storage::disk('public')->assertExists(substr($hero->fresh()->image_path, strlen('storage/')));
    }

    public function test_a_wrong_file_is_refused_in_plain_words_and_nothing_is_stored(): void
    {
        $event = $this->edition();
        $hero = $this->block($event, BlockType::Hero);

        $this->save($hero, ['title' => 'Nacht', 'image' => UploadedFile::fake()->create('brief.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('image');
        $this->save($hero, ['title' => 'Nacht', 'image' => $this->photo()->size(15361)])
            ->assertSessionHasErrors('image');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame($hero->image_path, $hero->fresh()->image_path);
    }

    public function test_photos_are_added_several_at_once_and_removed_one_by_one(): void
    {
        $event = $this->edition();
        $block = $this->block($event, BlockType::Photos);
        $count = $block->items()->count();

        $this->save($block, ['new_photos' => [$this->photo('een.jpg'), $this->photo('twee.jpg')], 'action' => 'stay'])
            ->assertSessionHasNoErrors();

        $items = $block->items()->get();
        $this->assertCount($count + 2, $items);
        $this->assertStringStartsWith('storage/blocks/', $items->last()->image_path);

        $added = $items->last();
        $this->save($block, ['items' => [['id' => (string) $added->id, 'remove' => '1']]])->assertSessionHasNoErrors();

        $this->assertModelMissing($added);
        Storage::disk('public')->assertMissing(substr($added->image_path, strlen('storage/')));
        $this->assertSame($count + 1, $block->items()->count());
    }

    public function test_a_new_column_can_come_with_a_photo(): void
    {
        $event = $this->edition();
        $block = $this->block($event, BlockType::Columns);

        $this->save($block, ['items' => [['title' => 'Nieuw', 'image' => $this->photo(), 'image_alt' => 'Logo', 'link_label' => 'Meer', 'link_url' => '/contact']]])
            ->assertSessionHasNoErrors();

        $item = $block->items()->get()->last();
        $this->assertSame('Nieuw', $item->title);
        $this->assertStringStartsWith('storage/blocks/', $item->image_path);
    }

    public function test_a_new_edition_copies_the_pages_of_the_latest_one_or_takes_the_standard_content(): void
    {
        $event = $this->edition(['starts_at' => '2027-06-01 17:00', 'ends_at' => '2027-06-02 08:30', 'location_name' => 'Zaal', 'location_address' => 'Straat 1']);
        $this->save($this->block($event, BlockType::Hero), ['title' => 'Zomer', 'image' => $this->photo()]);
        $photo = $this->block($event, BlockType::Hero)->image_path;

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
        $this->save($this->block($copy, BlockType::Hero), ['title' => 'Winter', 'remove_image' => '1']);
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
        $this->save($this->block($event, BlockType::Hero), ['title' => 'Nacht', 'image' => $this->photo()]);
        $photo = $this->block($event, BlockType::Hero)->image_path;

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
        $this->save($this->block($next, BlockType::Hero), ['title' => 'Alvast kijken']);
        $this->save($this->block($next, BlockType::TextImage), ['title' => 'Verborgen verhaal']);
        $this->post(route('panel.blocks.visibility', [$next, $this->block($next, BlockType::TextImage)]), ['visible' => '0']);

        foreach (BlockPage::cases() as $page) {
            $this->get(route('panel.pages.preview', [$next, $page->value]))->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('Voorbeeld van Straks')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        }

        $this->get(route('panel.pages.preview', $next))->assertSee('Alvast kijken')->assertDontSee('Verborgen verhaal');
    }

    public function test_a_request_larger_than_php_accepts_gets_a_clear_page(): void
    {
        $event = $this->edition();
        $hero = $this->block($event, BlockType::Hero);

        $this->call('POST', route('panel.blocks.update', [$event, $hero]), server: ['CONTENT_LENGTH' => (string) (2 ** 40)])
            ->assertStatus(413)
            ->assertSee('Dit is te groot om te versturen');
    }
}
