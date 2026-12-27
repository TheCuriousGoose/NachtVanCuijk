<?php

namespace Tests\Feature\Public;

use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Models\Classroom;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\User;
use App\Services\Content\PageBlocks;
use App\Support\Content\DefaultBlocks;
use PHPUnit\Framework\Attributes\DataProvider;

/** Signup, confirmation, competitions and terms as pages of blocks. */
class FormPagesTest extends PublicTestCase
{
    /** An edition without any block, as one made before the pages became blocks. */
    private function bareEvent(): Event
    {
        return Event::factory()->active()->create(['starts_at' => '2027-03-05 17:00:00']);
    }

    private function block(Event $event, BlockPage $page, BlockType $type): EventBlock
    {
        return $event->blocks()->forPage($page)->where('type', $type->value)->firstOrFail();
    }

    /** @return array<string, array{BlockPage, BlockType}> */
    public static function forms(): array
    {
        return [
            'signup' => [BlockPage::Signup, BlockType::SignupForm],
            'confirmation' => [BlockPage::Confirmation, BlockType::ConfirmationSummary],
            'competitions' => [BlockPage::Competitions, BlockType::CompetitionForm],
        ];
    }

    public function test_an_edition_without_blocks_still_has_its_forms_and_terms(): void
    {
        $event = $this->bareEvent();
        $this->gameFor($event, 'Valorant');

        $this->get('/inschrijven')->assertOk()->assertSee('action="'.route('signup.store').'"', false);
        $this->get('/competities')->assertOk()->assertSee('action="'.route('competitions.store').'"', false)->assertSee('Valorant');
        $this->get('/algemene-voorwaarden')->assertOk()->assertSee('<h2>1. Tickets</h2>', false)->assertSee('<br />', false);
        $this->withSession(['signup_confirmation' => $event->id, 'signup_ticket' => ['name' => 'Jan Jansen', 'classroom' => null]])
            ->get('/inschrijven/bevestiging')->assertOk()->assertSee('Jan Jansen')->assertSee('Bezoeker');
        $this->assertSame(0, EventBlock::count());
    }

    public function test_the_panel_gives_an_empty_page_its_standard_blocks_before_adding_to_it(): void
    {
        $event = $this->bareEvent();
        $this->actingAs(User::factory()->create());

        $this->post(route('panel.pages.store', [$event, 'signup']), ['type' => 'long-text'])->assertSessionHasNoErrors();

        $this->assertSame(
            [BlockType::SignupForm, BlockType::LongText],
            $event->blocks()->forPage(BlockPage::Signup)->ordered()->get()->pluck('type')->all(),
        );
        // Opening it again adds nothing.
        app(PageBlocks::class)->ensure($event, BlockPage::Signup);
        $this->assertSame(2, $event->blocks()->count());
        $this->get(route('panel.pages.index', [$event, 'terms']))->assertOk();
        $this->assertSame(1, $event->blocks()->forPage(BlockPage::Terms)->count());
        // Other pages may stay empty.
        $this->get(route('panel.pages.index', [$event, 'home']))->assertOk();
        $this->assertSame(0, $event->blocks()->forPage(BlockPage::Home)->count());
    }

    public function test_a_form_that_is_missing_between_other_blocks_is_shown_and_added(): void
    {
        $event = $this->bareEvent();
        $event->blocks()->create(['page' => BlockPage::Signup, 'type' => BlockType::LongText, 'position' => 1, 'title' => 'Vooraf']);

        $this->get('/inschrijven')->assertOk()->assertSeeInOrder(['Vooraf', 'Je gegevens']);

        app(PageBlocks::class)->ensure($event, BlockPage::Signup);
        $this->assertSame(2, $this->block($event, BlockPage::Signup, BlockType::SignupForm)->position);
    }

    #[DataProvider('forms')]
    public function test_a_form_cannot_be_hidden_removed_doubled_or_put_elsewhere(BlockPage $page, BlockType $type): void
    {
        $event = $this->currentEvent();
        $block = $this->block($event, $page, $type);
        $this->actingAs(User::factory()->create());

        $this->delete(route('panel.blocks.destroy', [$event, $block]))->assertSessionHas('error');
        $this->post(route('panel.blocks.visibility', [$event, $block]), ['visible' => 0])->assertSessionHas('error');
        $this->post(route('panel.blocks.duplicate', [$event, $block]));
        $this->post(route('panel.pages.store', [$event, $page->value]), ['type' => $type->value])->assertSessionHas('error');
        $this->post(route('panel.pages.store', [$event, 'home']), ['type' => $type->value])->assertSessionHas('error');

        $this->assertTrue($block->fresh()->is_visible);
        $this->assertSame(1, $event->blocks()->where('type', $type->value)->count());
    }

    public function test_the_texts_of_the_forms_come_from_their_blocks(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event);
        $this->block($event, BlockPage::Signup, BlockType::SignupForm)->update(['title' => 'Kom ook op {datum}', 'body' => 'Lees **eerst** dit.', 'button_label' => 'Ik kom']);
        $this->block($event, BlockPage::Competitions, BlockType::CompetitionForm)->update(['title' => 'Toernooien', 'body' => null, 'button_label' => null]);

        $this->get('/inschrijven')->assertSee('Kom ook op 5 maart 2027')->assertSee('<strong>eerst</strong>', false)->assertSeeInOrder(['Ik kom', '</button>'], false);
        // An empty button text gives the usual words.
        $this->get('/competities')->assertSee('Toernooien')->assertDontSee('public-section__intro', false)->assertSeeInOrder(['Inschrijven', '</button>'], false);
    }

    public function test_the_preview_cannot_send_anything_and_shows_no_visitor(): void
    {
        $event = $this->currentEvent();
        $this->gameFor($event);
        Classroom::factory()->create();
        $this->actingAs(User::factory()->create());
        $this->withSession(['signup_confirmation' => $event->id, 'signup_ticket' => ['name' => 'Echte Bezoeker', 'classroom' => '9.99']]);

        foreach (['signup' => 'signup.store', 'competitions' => 'competitions.store', 'contact' => 'contact.store'] as $page => $route) {
            $this->get(route('panel.pages.preview', [$event, $page]))->assertOk()
                ->assertSee('method="dialog"', false)
                ->assertDontSee('action="'.route($route).'"', false)
                ->assertSee('In het voorbeeld kun je niets versturen.');
        }

        $this->get(route('panel.pages.preview', [$event, 'confirmation']))->assertOk()
            ->assertSee('Sam Voorbeeld')->assertDontSee('Echte Bezoeker')->assertDontSee('9.99');
    }

    public function test_long_text_shows_subheadings_and_lists_and_nothing_harmful(): void
    {
        $event = $this->currentEvent();
        $this->block($event, BlockPage::Terms, BlockType::LongText)->update(['body' => implode("\n", [
            '# Groot', '', '## Kop op {datum}', '', '### Klein', '', 'Eerste regel\\', 'tweede regel', '',
            '- een', '- twee', '', 'tussen', '', '1. eerst', '', '<script>alert(1)</script>', '', '<img src=x onerror=alert(1)>', '',
            '[klik](javascript:alert(1))',
        ])]);

        $html = $this->get('/algemene-voorwaarden')->assertOk()
            ->assertSee('<h2>Groot</h2>', false)
            ->assertSee('<h2>Kop op 5 maart 2027</h2>', false)
            ->assertSee('<h3>Klein</h3>', false)
            ->assertSee("Eerste regel<br />\ntweede regel", false)
            ->assertSee('<li>een</li>', false)
            ->assertSee('<ol>', false)
            ->getContent();

        $this->assertSame(1, substr_count($html, '<h1'));

        foreach (['<script>alert', 'onerror', 'javascript:'] as $harmful) {
            $this->assertStringNotContainsString($harmful, $html);
        }
    }

    public function test_the_migration_adds_the_pages_only_where_an_edition_has_none(): void
    {
        $empty = $this->bareEvent();
        $own = Event::factory()->create();
        $own->blocks()->create(['page' => BlockPage::Terms, 'type' => BlockType::LongText, 'position' => 1, 'title' => 'Eigen', 'is_visible' => false]);
        $migration = require database_path('migrations/2026_12_27_000500_give_editions_form_and_terms_blocks.php');

        $migration->up();
        $migration->up();

        $types = fn (Event $event) => $event->blocks()->orderBy('page')->get()->map(fn (EventBlock $block) => $block->page->value.' '.$block->type->value)->all();
        $expected = ['competitions competition-form', 'confirmation confirmation-summary', 'signup signup-form', 'terms long-text'];
        $this->assertSame($expected, $types($empty));
        $this->assertSame($expected, $types($own));
        $this->assertSame('Eigen', $this->block($own, BlockPage::Terms, BlockType::LongText)->title);
        // The other pages are not its business.
        $this->assertSame(0, $empty->blocks()->forPage(BlockPage::Home)->count());
        $this->assertSame(DefaultBlocks::for(BlockPage::Terms)[0]->body, $this->block($empty, BlockPage::Terms, BlockType::LongText)->body);
    }

    public function test_a_photo_caption_can_be_written_on_the_simple_form(): void
    {
        $event = $this->currentEvent();
        $block = $this->block($event, BlockPage::Home, BlockType::Photos);
        $this->actingAs(User::factory()->create());
        $this->get(route('panel.blocks.edit', [$event, $block]))->assertSee('Bijschrift onder de foto');

        $this->put(route('panel.blocks.update', [$event, $block]), [
            'title' => $block->title,
            'items' => $block->items->map(fn ($item, $index) => ['id' => $item->id, 'title' => $index === 0 ? 'Vol lokaal' : '', 'image_alt' => $item->image_alt, 'image_focus' => 'center'])->all(),
            'action' => 'save',
        ])->assertSessionHasNoErrors();

        $html = $this->get('/')->assertSee('<figcaption class="public-photos__caption">Vol lokaal</figcaption>', false)->getContent();
        $this->assertSame(1, substr_count($html, '<figcaption'));
    }

    public function test_a_request_that_is_too_large_gets_json_when_json_is_asked(): void
    {
        $event = $this->bareEvent();
        $this->actingAs(User::factory()->create());
        $url = "/panel/edities/{$event->id}/paginas/home/bewerken/photos";
        $server = ['CONTENT_LENGTH' => (string) (2 ** 40)];

        $this->call('POST', $url, server: $server + ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(413)->assertJsonStructure(['message']);
        $this->call('POST', $url, server: $server)->assertStatus(413)->assertViewIs('panel.system.too-large');
    }
}
