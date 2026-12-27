<?php

namespace Tests\Feature\Public;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Services\Content\PageBlocks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

abstract class PublicTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Http::preventStrayRequests();
        Mail::fake();

        // Keys from a local .env must not reach Google; RecaptchaTest sets its own.
        config(['services.recaptcha.site_key' => null, 'services.recaptcha.secret_key' => null]);
    }

    /**
     * The current edition with the standard pages, as the panel creates one.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function currentEvent(array $attributes = []): Event
    {
        $event = Event::factory()->active()->create($attributes + [
            'starts_at' => '2027-03-05 17:00:00',
            'snack_car_price' => 7.5,
        ]);
        app(PageBlocks::class)->createDefaults($event);

        return $event;
    }

    protected function olderEvent(): Event
    {
        return Event::factory()->create(['starts_at' => '2026-12-04 17:00:00']);
    }

    protected function gameFor(Event $event, string $title = 'Rocket League'): CompetitionGame
    {
        $game = CompetitionGame::factory()->create(['title' => $title]);
        $event->competitionGames()->attach($game);

        return $game;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function signupInput(?Classroom $classroom = null, array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Jan',
            'last_name' => 'Jansen',
            'student_number' => '123456',
            'email' => 'jan@example.com',
            'visitor' => '0',
            'snack_car' => '1',
            'classroom_id' => $classroom?->id ?? Classroom::query()->firstOrCreate(['number' => 'A0.01'], ['capacity' => 10])->id,
        ], $overrides);
    }
}
