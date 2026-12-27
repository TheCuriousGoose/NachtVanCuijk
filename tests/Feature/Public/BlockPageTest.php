<?php

namespace Tests\Feature\Public;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\Signup;
use App\Services\Content\EventPage;
use App\Services\Editions\CurrentEdition;
use Illuminate\Support\Facades\DB;

/** The pages built from blocks: whatever the organisation makes of them must look right. */
class BlockPageTest extends PublicTestCase
{
    /** An edition without any block. */
    private function blankEvent(array $attributes = []): Event
    {
        return Event::factory()->active()->create($attributes + ['starts_at' => '2027-03-05 17:00:00', 'snack_car_price' => 7.5]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    private function block(Event $event, BlockType $type, array $attributes = [], array $items = [], BlockPage $page = BlockPage::Home): EventBlock
    {
        $block = EventBlock::create($attributes + [
            'event_id' => $event->id,
            'page' => $page,
            'type' => $type,
            'position' => EventBlock::query()->where('event_id', $event->id)->count() + 1,
        ]);

        foreach ($items as $index => $item) {
            EventBlockItem::create($item + ['event_block_id' => $block->id, 'position' => $index + 1]);
        }

        return $block;
    }

    public function test_blocks_show_in_their_order_and_hidden_ones_do_not(): void
    {
        $event = $this->blankEvent();
        $this->block($event, BlockType::TextImage, ['title' => 'Als tweede', 'position' => 2]);
        $this->block($event, BlockType::TextImage, ['title' => 'Als eerste', 'position' => 1]);
        $this->block($event, BlockType::TextImage, ['title' => 'Verborgen', 'is_visible' => false]);
        $this->block($event, BlockType::TextImage, ['title' => 'Andere pagina'], page: BlockPage::About);

        $this->get('/')
            ->assertSeeInOrder(['Als eerste', 'Als tweede'])
            ->assertDontSee('Verborgen')
            ->assertDontSee('Andere pagina');
    }

    public function test_an_emptied_page_stays_empty_but_keeps_a_heading(): void
    {
        $this->blankEvent();

        foreach (['/' => 'Nacht van Cuijk', '/over-ons' => 'Over ons', '/make-a-wish' => 'Make-A-Wish'] as $url => $title) {
            $this->get($url)
                ->assertOk()
                ->assertSee('<h1 class="visually-hidden">'.$title.'</h1>', false)
                ->assertDontSee('public-section', false)
                ->assertDontSee('Een Terugblik');
        }
    }

    public function test_blocks_without_content_render_nothing(): void
    {
        $event = $this->blankEvent(['signups_open' => true]);

        foreach (BlockType::cases() as $type) {
            if ($type !== BlockType::Hero) {
                $this->block($event, $type);
            }
        }

        $html = $this->get('/')->assertOk()->getContent();

        foreach (['public-facts', 'public-story', 'public-steps', 'public-games', 'public-photos', 'public-rooms', 'public-cta', 'public-columns', 'public-sponsors', 'public-timeline'] as $class) {
            $this->assertStringNotContainsString('class="'.$class, $html);
            $this->assertStringNotContainsString(' '.$class.'"', $html);
        }
    }

    public function test_placeholders_are_filled_in_and_typed_markup_is_harmless(): void
    {
        $event = $this->blankEvent();
        $this->block($event, BlockType::TextImage, [
            'title' => '<i>Op {datum}</i>',
            'body' => "**Vanaf {tijd}** in {locatie} <script>alert(1)</script>\n\n[klik](javascript:alert(1))",
            'button_label' => 'Kaarten {onbekend}',
            'button_url' => 'javascript:alert(1)',
        ]);

        $this->get('/')
            ->assertSee('&lt;i&gt;Op 5 maart 2027&lt;/i&gt;', false)
            ->assertSee('<strong>Vanaf 17:00</strong> in Koning Willem 1 College', false)
            ->assertDontSee('<script>alert', false)
            ->assertDontSee('javascript:', false)
            ->assertDontSee('Kaarten');
    }

    public function test_links_lead_only_to_own_pages_the_web_or_mail(): void
    {
        $event = $this->blankEvent();
        foreach (['/contact', 'https://example.test/a', 'mailto:hallo@example.test', '//evil.test', 'data:text/html,x', 'ftp://x.test'] as $index => $url) {
            $this->block($event, BlockType::TextImage, ['title' => 'T'.$index, 'button_label' => 'Knop '.$index, 'button_url' => $url]);
        }

        $response = $this->get('/');

        $this->assertMatchesRegularExpression('~href="https://example\.test/a"\s+target="_blank" rel="noopener noreferrer"~', $response->getContent());
        $response
            ->assertSee('href="'.url('/contact').'"', false)
            ->assertSee('href="mailto:hallo@example.test"', false)
            ->assertDontSee('Knop 3')
            ->assertDontSee('Knop 4')
            ->assertDontSee('Knop 5')
            ->assertDontSee('evil.test', false);
    }

    public function test_photo_stories_switch_sides(): void
    {
        $event = $this->blankEvent();
        $photo = ['image_path' => 'images/home/welcome-1400.jpg'];
        $this->block($event, BlockType::TextImage, ['title' => 'Een'] + $photo);
        $this->block($event, BlockType::TextImage, ['title' => 'Zonder foto']);
        $this->block($event, BlockType::TextImage, ['title' => 'Twee'] + $photo);
        $this->block($event, BlockType::TextImage, ['title' => 'Drie'] + $photo);

        preg_match_all('/<section class="(public-story[^"]*)"/', $this->get('/')->getContent(), $found);

        $this->assertSame([
            'public-story', 'public-story public-story--plain', 'public-story public-story--reverse', 'public-story',
        ], $found[1]);
    }

    public function test_any_number_of_photos_and_missing_files(): void
    {
        $event = $this->blankEvent();
        $block = $this->block($event, BlockType::Photos, ['title' => 'Foto\'s']);
        $count = function (int $photos) use ($block): array {
            $block->items()->delete();
            foreach (range(1, $photos) as $position) {
                $block->items()->create(['position' => $position, 'image_path' => 'images/home/table-1400.jpg']);
            }
            $block->items()->create(['position' => $photos + 1, 'image_path' => 'images/home/bestaat-niet.jpg']);
            $html = $this->get('/')->assertOk()->getContent();

            return [substr_count($html, 'public-photos__lead"'), substr_count($html, 'class="public-photos__image"')];
        };

        $this->assertSame([1, 1], $count(1));
        // Two photos are a pair, without the wide one.
        $this->assertSame([0, 2], $count(2));
        $this->assertSame([1, 3], $count(3));
        $this->assertSame([1, 12], $count(12));
    }

    public function test_call_to_action_changes_at_fifty_signups_and_hides_when_closed(): void
    {
        $event = $this->blankEvent(['signups_open' => true]);
        $this->block($event, BlockType::CallToAction, ['title' => 'Kom ook'], [['title' => 'Het gaat hard', 'body' => 'Nu {datum}']]);
        Signup::factory()->count(49)->visitor()->for($event)->create();

        $this->get('/')->assertSee('Kom ook')->assertDontSee('Het gaat hard');

        Signup::factory()->visitor()->for($event)->create();

        $this->get('/')->assertSee('Het gaat hard')->assertSee('Nu 5 maart 2027')->assertDontSee('Kom ook');

        $event->update(['signups_open' => false]);

        $this->get('/')->assertDontSee('Het gaat hard')->assertDontSee('public-cta', false);
    }

    public function test_hero_says_when_signups_are_closed(): void
    {
        $event = $this->blankEvent(['signups_open' => false]);
        $this->block($event, BlockType::Hero, ['title' => 'Nacht', 'button_label' => 'Doe mee', 'button_url' => '/inschrijven']);

        $this->get('/')->assertSee('Inschrijving gesloten')->assertDontSee('Doe mee');
    }

    public function test_only_the_data_of_the_blocks_is_queried(): void
    {
        $event = $this->blankEvent(['signups_open' => true]);
        Classroom::factory()->create();
        $this->block($event, BlockType::TextImage, ['title' => 'Alleen tekst']);

        DB::enableQueryLog();
        $data = app(EventPage::class)->data(BlockPage::Home, $event);
        $queries = implode("\n", array_column(DB::getQueryLog(), 'query'));

        foreach (['classrooms', 'signups', 'sponsors', 'competition_games', 'timeline_items'] as $table) {
            $this->assertStringNotContainsString($table, $queries);
        }
        $this->assertCount(1, $data['blocks']);
    }

    public function test_more_blocks_and_items_do_not_add_queries(): void
    {
        $this->currentEvent();
        $count = function (): int {
            // As a request of its own: what is read once per request is read again.
            $this->app->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get('/')->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $count();

        $event = app(CurrentEdition::class)->active();
        foreach (range(1, 5) as $number) {
            $this->block($event, BlockType::Columns, [], [['title' => 'A'], ['title' => 'B']]);
        }

        $this->assertSame($before, $count());
    }

    public function test_the_preview_of_another_edition_is_marked_and_not_indexed(): void
    {
        $this->blankEvent();
        $next = Event::factory()->create(['starts_at' => '2027-09-10 17:00:00']);
        $this->block($next, BlockType::TextImage, ['title' => 'Straks', 'body' => 'Op {datum}']);

        $html = app(EventPage::class)->view(BlockPage::Home, $next, preview: true)->render();

        $this->assertStringContainsString('Voorbeeld van', $html);
        $this->assertStringContainsString('content="noindex, nofollow"', $html);
        $this->assertStringContainsString('Op 10 september 2027', $html);
        $this->get('/')->assertDontSee('Voorbeeld van')->assertDontSee('Straks')->assertSee('content="index, follow"', false);
    }
}
