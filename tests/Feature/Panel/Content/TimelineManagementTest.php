<?php

namespace Tests\Feature\Panel\Content;

use App\Models\TimelineItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class TimelineManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->actingAs($this->panelUser());
    }

    public function test_overview_is_oldest_first_and_has_an_empty_state(): void
    {
        $this->get(route('panel.timeline.index'))->assertOk()->assertSee('De tijdlijn is nog leeg.');

        TimelineItem::factory()->create(['title' => 'Later', 'happened_on' => '2023-12-21']);
        TimelineItem::factory()->create(['title' => 'Eerder', 'happened_on' => '2019-12-19']);

        $this->get(route('panel.timeline.index'))
            ->assertOk()
            ->assertSeeInOrder(['19-12-2019', 'Eerder', '21-12-2023', 'Later']);
    }

    public function test_an_item_needs_no_text_or_photo(): void
    {
        $this->post(route('panel.timeline.store'), ['title' => 'Start', 'happened_on' => '2019-12-19'])
            ->assertSessionHasNoErrors();

        $item = TimelineItem::query()->sole();
        $this->assertSame('2019-12-19', $item->happened_on->format('Y-m-d'));
        $this->assertNull($item->description);
        $this->assertNull($item->image_path);
    }

    /** @return array<string, array{string, string}> */
    public static function invalidInput(): array
    {
        return [
            'no title' => ['title', ''],
            'no date' => ['happened_on', ''],
            'dutch date' => ['happened_on', '19-12-2019'],
            'impossible date' => ['happened_on', '2019-02-30'],
            'too early' => ['happened_on', '0019-12-19'],
            'long text' => ['description', str_repeat('a', 5001)],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $field, string $value): void
    {
        $this->post(route('panel.timeline.store'), array_merge(['title' => 'Start', 'happened_on' => '2019-12-19'], [$field => $value]))
            ->assertSessionHasErrors($field);

        $this->assertSame(0, TimelineItem::query()->count());
    }

    public function test_the_edit_form_shows_the_stored_values(): void
    {
        $item = TimelineItem::factory()->create(['title' => 'Start', 'happened_on' => '2019-12-19', 'description' => 'De eerste nacht.']);

        $this->get(route('panel.timeline.edit', $item))
            ->assertOk()
            ->assertSee('value="Start"', false)
            ->assertSee('value="2019-12-19"', false)
            ->assertSee('De eerste nacht.</textarea>', false)
            ->assertDontSee('Foto verwijderen');
    }

    public function test_a_failed_submit_keeps_the_text(): void
    {
        $this->followingRedirects()
            ->from(route('panel.timeline.create'))
            ->post(route('panel.timeline.store'), ['title' => '', 'happened_on' => '2019-12-19', 'description' => 'Onthouden tekst'])
            ->assertSee('Onthouden tekst</textarea>', false)
            ->assertSee('value="2019-12-19"', false);
    }

    public function test_the_photo_can_be_removed(): void
    {
        $item = $this->itemWithPhoto();

        $this->get(route('panel.timeline.edit', $item))->assertSee('Foto verwijderen');
        $this->put(route('panel.timeline.update', $item), $this->input(['remove_image' => '1']))->assertSessionHasNoErrors();

        $this->assertNull($item->refresh()->image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_new_photo_wins_over_removing(): void
    {
        $item = $this->itemWithPhoto();

        $this->put(route('panel.timeline.update', $item), $this->input([
            'remove_image' => '1',
            'image' => UploadedFile::fake()->image('new.jpg'),
        ]))->assertSessionHasNoErrors();

        $path = $item->refresh()->image_path;
        $this->assertNotNull($path);
        $this->assertSame([substr($path, 8)], Storage::disk('public')->allFiles());
    }

    public function test_a_new_item_shows_on_the_about_page(): void
    {
        $this->post(route('panel.timeline.store'), $this->input(['title' => 'Eerste nacht']));

        $this->get(route('about'))->assertOk()->assertSee('Eerste nacht');
    }

    public function test_texts_are_escaped(): void
    {
        $item = TimelineItem::factory()->create(['title' => '<b>Vet</b>', 'description' => '</textarea><script>alert(1)</script>']);

        foreach ([route('panel.timeline.index'), route('panel.timeline.edit', $item)] as $url) {
            $this->get($url)
                ->assertDontSee('<b>Vet</b>', false)
                ->assertDontSee('<script>alert(1)</script>', false);
        }
    }

    private function itemWithPhoto(): TimelineItem
    {
        Storage::disk('public')->put('timeline/old.png', 'old');

        return TimelineItem::factory()->create(['image_path' => 'storage/timeline/old.png']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return $overrides + ['title' => 'Start', 'happened_on' => '2019-12-19'];
    }
}
