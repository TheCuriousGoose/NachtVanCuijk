<?php

namespace Tests\Feature\Public;

use App\Enums\BlockType;
use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlockItem;
use App\Models\Signup;

class CallToActionTest extends PublicTestCase
{
    public function test_the_text_for_a_busy_event_shows_the_live_number(): void
    {
        $event = $this->currentEvent();
        Signup::factory()->count(51)->for($event)->create();

        $this->get('/')
            ->assertSee('Er zijn al 51 inschrijvingen.')
            ->assertDontSee('{aanmeldingen}')
            ->assertDontSee('de 80');
    }

    public function test_the_migration_replaces_only_the_untouched_default(): void
    {
        $migration = require database_path('migrations/2026_12_27_000900_replace_fixed_signup_number_in_call_to_action.php');
        $old = 'We zijn hard op weg naar de 80 en voor de 80ste inschrijving hebben wij iets leuks klaar staan. Meld je snel aan en wie weet gaat deze prijs met jou mee!';
        $untouched = $this->item($this->currentEvent(), $old);
        $written = $this->item($this->olderEvent(), 'Eigen tekst over de 80ste.');

        $migration->up();

        $this->assertStringContainsString('{aanmeldingen}', $untouched->fresh()->body);
        $this->assertSame('Eigen tekst over de 80ste.', $written->fresh()->body);
    }

    private function item(Event $event, string $body): EventBlockItem
    {
        $block = $event->blocks()->where('type', BlockType::CallToAction->value)->first()
            ?? $event->blocks()->create(['page' => StandardPage::Home, 'type' => BlockType::CallToAction, 'position' => 1]);
        $item = $block->items()->first() ?? $block->items()->create(['position' => 1]);
        $item->update(['body' => $body]);

        return $item;
    }
}
