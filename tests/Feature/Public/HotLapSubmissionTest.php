<?php

namespace Tests\Feature\Public;

use App\Models\HotLap;
use PHPUnit\Framework\Attributes\DataProvider;

class HotLapSubmissionTest extends PublicTestCase
{
    /** @return array<string, array{string, int}> */
    public static function validTimes(): array
    {
        return [
            'colon' => ['1:16:330', 76_330],
            'dot' => ['1:16.330', 76_330],
            'short fraction' => ['1:16.33', 76_330],
            'two digit minutes' => ['12:00.5', 720_500],
        ];
    }

    #[DataProvider('validTimes')]
    public function test_lap_time_is_stored(string $time, int $milliseconds): void
    {
        $event = $this->currentEvent();
        $this->olderEvent();

        $this->post('/f1-hotlaps', ['name' => 'Alex Cooper', 'time' => $time])
            ->assertRedirect(route('hot-laps.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hot_laps', ['event_id' => $event->id, 'name' => 'Alex Cooper', 'lap_time_ms' => $milliseconds]);
        $this->get('/f1-hotlaps')->assertSee('Rondetijd opgeslagen.');
    }

    /** @return array<string, array{mixed}> */
    public static function invalidTimes(): array
    {
        return [
            'empty' => [''],
            'no minutes' => ['16.330'],
            'seconds above 59' => ['1:60.000'],
            'no fraction' => ['1:16'],
            'long fraction' => ['1:16.3300'],
            'text' => ['snel'],
            'zero' => ['0:00.000'],
            'array' => [['1:16.330']],
        ];
    }

    #[DataProvider('invalidTimes')]
    public function test_invalid_time_is_rejected(mixed $time): void
    {
        $this->currentEvent();

        $this->from('/f1-hotlaps')
            ->post('/f1-hotlaps', ['name' => 'Alex Cooper', 'time' => $time])
            ->assertRedirect('/f1-hotlaps')
            ->assertSessionHasErrors('time');

        $this->assertSame(0, HotLap::query()->count());
    }

    public function test_name_is_required_and_limited(): void
    {
        $this->currentEvent();

        $this->post('/f1-hotlaps', ['name' => '', 'time' => '1:16.330'])->assertSessionHasErrors('name');
        $this->post('/f1-hotlaps', ['name' => str_repeat('a', 256), 'time' => '1:16.330'])->assertSessionHasErrors('name');

        $this->assertSame(0, HotLap::query()->count());
    }

    public function test_submitted_name_is_escaped(): void
    {
        $this->currentEvent();

        $this->post('/f1-hotlaps', ['name' => '<img src=x onerror=alert(1)>', 'time' => '1:16.330']);

        $this->get('/f1-hotlaps')
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<img src=x', false);
    }

    public function test_lap_time_without_an_event_is_not_stored(): void
    {
        $this->olderEvent();

        $this->post('/f1-hotlaps', ['name' => 'Alex', 'time' => '1:16.330'])
            ->assertRedirect(route('hot-laps.index'));

        $this->assertSame(0, HotLap::query()->count());
    }

    public function test_posting_the_form_is_throttled(): void
    {
        $this->currentEvent();

        for ($attempt = 1; $attempt <= 30; $attempt++) {
            $this->post('/f1-hotlaps', ['name' => 'Alex', 'time' => '1:16.330']);
        }

        $this->post('/f1-hotlaps', ['name' => 'Alex', 'time' => '1:16.330'])
            ->assertRedirect(route('hot-laps.index'))
            ->assertSessionHas('error');

        $this->assertSame(30, HotLap::query()->count());
    }

    public function test_the_page_is_in_dutch(): void
    {
        $this->currentEvent();

        $this->get('/f1-hotlaps')
            ->assertOk()
            ->assertSeeInOrder(['F1 hotlap invoeren', 'Voornaam en achternaam', 'Rondetijd (m:ss:ms)', 'Opslaan', 'Naam en achternaam', 'Rondetijd'])
            ->assertSee('placeholder="bijv. Alex Cooper"', false)
            ->assertSee('placeholder="bijv. 1:16:330"', false)
            ->assertDontSee('Submit');
    }
}
