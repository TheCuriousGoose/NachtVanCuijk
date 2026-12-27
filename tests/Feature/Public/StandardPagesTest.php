<?php

namespace Tests\Feature\Public;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The pages for signing up, the competitions and the terms became pages of blocks. The fixtures hold
 * what a visitor could read on them before; change them only when the standard texts change.
 */
class StandardPagesTest extends PublicTestCase
{
    /** @return array<string, array{string}> */
    public static function states(): array
    {
        $states = ['signup-open', 'signup-full', 'signup-closed', 'signup-without-edition',
            'confirmation-participant', 'confirmation-visitor',
            'competitions-games', 'competitions-none', 'competitions-without-edition',
            'terms', 'terms-without-edition'];

        return array_combine($states, array_map(fn (string $state) => [$state], $states));
    }

    #[DataProvider('states')]
    public function test_the_visible_text_is_what_it_was(string $state): void
    {
        $html = $this->page($state);
        preg_match('~<main[^>]*>(.*)</main>~s', $html, $main);
        // Every tag counts as a space; what a screen shows is the words in order.
        $text = preg_replace('~<(option|script|style)\b.*?</\1>~s', ' ', $main[1]);
        $text = html_entity_decode(preg_replace('~<[^>]*>~', ' ', $text), ENT_QUOTES | ENT_HTML5);
        $text = trim(preg_replace('~\s+~u', ' ', $text))."\n";

        $fixture = __DIR__."/fixtures/pages/{$state}.txt";

        $this->assertSame(str_replace("\r\n", "\n", file_get_contents($fixture)), $text);
    }

    private function page(string $state): string
    {
        $event = str_ends_with($state, 'without-edition') ? null : $this->currentEvent();

        if ($event !== null && $state !== 'signup-closed') {
            $this->classrooms($event, $state === 'signup-full');
        }

        if ($state === 'signup-closed') {
            $event->update(['signups_open' => false]);
        }

        if ($state === 'competitions-games') {
            $this->gameFor($event, 'Valorant');
            $this->gameFor($event, 'Rocket League');
        }

        if (str_starts_with($state, 'confirmation')) {
            $visitor = $state === 'confirmation-visitor';
            $this->withSession(['signup_ticket' => [
                'event' => $event->id, 'name' => 'Jan Jansen', 'classroom' => $visitor ? null : '1.19C',
                'email' => 'jan@example.com', 'snack_car' => ! $visitor, 'mailed' => true, 'at' => now()->getTimestamp(),
            ]]);
        }

        $url = match (strtok($state, '-')) {
            'signup' => '/signup',
            'confirmation' => '/signup/confirmation',
            'competitions' => '/competitions',
            'terms' => '/terms',
        };

        return $this->get($url)->assertOk()->getContent();
    }

    private function classrooms(Event $event, bool $full): void
    {
        $first = Classroom::factory()->create(['number' => '1.19C', 'capacity' => $full ? 1 : 12]);
        $second = Classroom::factory()->create(['number' => '2.05B', 'capacity' => 1]);
        Signup::factory()->for($event)->for($second)->create();

        if ($full) {
            Signup::factory()->for($event)->for($first)->create();
        }
    }
}
