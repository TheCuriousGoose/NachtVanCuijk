<?php

namespace Tests\Feature\Panel;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

abstract class PanelTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // The panel nav and footer link to the public home page; stand in for it until it exists.
        if (! Route::has('home')) {
            Route::get('/_dummy/home', fn () => '')->name('home');
        }

        Route::getRoutes()->refreshNameLookups();
    }

    protected function panelUser(string $username = 'panel'): User
    {
        return User::query()->where('username', $username)->first()
            ?? User::factory()->create(['username' => $username]);
    }

    protected function activeEvent(): Event
    {
        return Event::factory()->active()->create();
    }

    protected function signup(Event $event, array $attributes = []): Signup
    {
        return Signup::factory()->create(array_merge([
            'event_id' => $event->getKey(),
            'classroom_id' => Classroom::factory()->create()->getKey(),
            'email' => fake()->unique()->safeEmail(),
        ], $attributes));
    }
}
