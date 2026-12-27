<?php

namespace Tests\Feature\Panel\Editions;

use App\Models\Classroom;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

class ClassroomManagementTest extends PanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs($this->panelUser());
    }

    public function test_overview_shows_capacity_and_occupancy_of_the_current_edition(): void
    {
        $old = Event::factory()->create(['starts_at' => '2026-06-19 17:00:00']);
        $current = Event::factory()->active()->create(['name' => 'Wintereditie']);
        $classroom = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 24]);
        $this->signup($old, ['classroom_id' => $classroom->id]);
        $this->signup($old, ['classroom_id' => $classroom->id]);
        $this->signup($current, ['classroom_id' => $classroom->id]);

        $response = $this->get(route('panel.classrooms.index'))
            ->assertOk()
            ->assertSee('1.19C')
            ->assertSee('Wintereditie')
            ->assertSee('Klaslokalen worden door alle edities gedeeld.')
            ->assertSee(route('panel.classrooms.create'))
            ->assertSee(route('panel.classrooms.edit', $classroom));

        $listed = $response->viewData('classrooms')->firstWhere('id', $classroom->id);
        $this->assertSame(1, $listed->signups_count);
        $this->assertSame(3, $listed->total_signups_count);
    }

    public function test_overview_without_an_edition_or_classrooms(): void
    {
        $this->get(route('panel.classrooms.index'))
            ->assertOk()
            ->assertSee('Er zijn nog geen klaslokalen.');

        Classroom::factory()->create(['number' => '2.01']);

        $this->get(route('panel.classrooms.index'))->assertOk()->assertSee('2.01');
    }

    public function test_overview_offers_deletion_only_for_unused_classrooms(): void
    {
        $unused = Classroom::factory()->create();
        $used = Classroom::factory()->create();
        $this->signup(Event::factory()->create(), ['classroom_id' => $used->id]);
        $this->activeEvent();

        $this->get(route('panel.classrooms.index'))
            ->assertOk()
            ->assertSee('id="delete-'.$unused->id.'"', false)
            ->assertDontSee('id="delete-'.$used->id.'"', false);
    }

    public function test_the_forms_render(): void
    {
        $classroom = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 24]);

        $this->get(route('panel.classrooms.create'))
            ->assertOk()
            ->assertSee(route('panel.classrooms.store'))
            ->assertSee('Klaslokalen worden door alle edities gedeeld.');

        $this->get(route('panel.classrooms.edit', $classroom))
            ->assertOk()
            ->assertSee('value="1.19C"', false)
            ->assertSee('value="24"', false)
            ->assertSee(route('panel.classrooms.update', $classroom))
            ->assertSee('Klaslokalen worden door alle edities gedeeld.');
    }

    public function test_a_classroom_is_stored_with_a_trimmed_number(): void
    {
        $this->post(route('panel.classrooms.store'), ['number' => '  1.19C  ', 'capacity' => ' 24 '])
            ->assertRedirect(route('panel.classrooms.index'))
            ->assertSessionHas('success');

        $classroom = Classroom::query()->sole();
        $this->assertSame('1.19C', $classroom->number);
        $this->assertSame(24, $classroom->capacity);
    }

    /** @return array<string, array{string}> */
    public static function capacityBounds(): array
    {
        return ['zero' => ['0'], 'thousand' => ['1000']];
    }

    #[DataProvider('capacityBounds')]
    public function test_the_capacity_bounds_are_allowed(string $capacity): void
    {
        $this->post(route('panel.classrooms.store'), ['number' => '1.01', 'capacity' => $capacity])
            ->assertSessionHasNoErrors();

        $this->assertSame((int) $capacity, Classroom::query()->sole()->capacity);
    }

    /** @return array<string, array{string, string, string}> */
    public static function invalidInput(): array
    {
        return [
            'no number' => ['', '10', 'number'],
            'blank number' => ['   ', '10', 'number'],
            'long number' => [str_repeat('1', 51), '10', 'number'],
            'taken number' => ['1.19C', '10', 'number'],
            'taken number with spaces' => [' 1.19C ', '10', 'number'],
            'no capacity' => ['1.01', '', 'capacity'],
            'negative capacity' => ['1.01', '-1', 'capacity'],
            'too large capacity' => ['1.01', '1001', 'capacity'],
            'fraction' => ['1.01', '2,5', 'capacity'],
            'text' => ['1.01', 'veel', 'capacity'],
        ];
    }

    #[DataProvider('invalidInput')]
    public function test_invalid_input_is_refused(string $number, string $capacity, string $error): void
    {
        Classroom::factory()->create(['number' => '1.19C']);

        $this->from(route('panel.classrooms.create'))
            ->post(route('panel.classrooms.store'), ['number' => $number, 'capacity' => $capacity])
            ->assertRedirect(route('panel.classrooms.create'))
            ->assertSessionHasErrors($error);

        $this->assertSame(1, Classroom::query()->count());
    }

    public function test_a_failed_submit_keeps_the_input_and_shows_the_error(): void
    {
        Classroom::factory()->create(['number' => '1.19C']);

        $this->followingRedirects()
            ->from(route('panel.classrooms.create'))
            ->post(route('panel.classrooms.store'), ['number' => '1.19C', 'capacity' => '31'])
            ->assertOk()
            ->assertSee('value="1.19C"', false)
            ->assertSee('value="31"', false)
            ->assertSee('Er bestaat al een klaslokaal met dit nummer.');
    }

    public function test_a_classroom_keeps_its_own_number_but_cannot_take_another(): void
    {
        $classroom = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 10]);
        Classroom::factory()->create(['number' => '2.01']);

        $this->put(route('panel.classrooms.update', $classroom), ['number' => '1.19C', 'capacity' => '12'])
            ->assertRedirect(route('panel.classrooms.index'))
            ->assertSessionHas('success');
        $this->assertSame(12, $classroom->refresh()->capacity);

        $this->put(route('panel.classrooms.update', $classroom), ['number' => '2.01', 'capacity' => '12'])
            ->assertSessionHasErrors('number');
        $this->assertSame('1.19C', $classroom->refresh()->number);
    }

    public function test_a_number_taken_by_a_simultaneous_request_is_a_validation_error(): void
    {
        $this->justBefore('insert into', fn () => Classroom::query()->insert(['number' => '3.01', 'capacity' => 5]));

        $this->from(route('panel.classrooms.create'))
            ->post(route('panel.classrooms.store'), ['number' => '3.01', 'capacity' => '10'])
            ->assertRedirect(route('panel.classrooms.create'))
            ->assertSessionHasErrors(['number' => 'Er bestaat al een klaslokaal met dit nummer.']);

        $this->assertSame(5, Classroom::query()->sole()->capacity);
    }

    public function test_renaming_to_a_number_taken_by_a_simultaneous_request_is_a_validation_error(): void
    {
        $classroom = Classroom::factory()->create(['number' => '1.01']);
        $this->justBefore('update', fn () => Classroom::query()->insert(['number' => '3.01', 'capacity' => 5]));

        $this->from(route('panel.classrooms.edit', $classroom))
            ->put(route('panel.classrooms.update', $classroom), ['number' => '3.01', 'capacity' => '10'])
            ->assertRedirect(route('panel.classrooms.edit', $classroom))
            ->assertSessionHasErrors('number');

        $this->assertSame('1.01', $classroom->refresh()->number);
    }

    public function test_capacity_below_the_occupancy_is_saved_with_a_warning(): void
    {
        $current = $this->activeEvent();
        $classroom = Classroom::factory()->create(['number' => '1.19C', 'capacity' => 10]);
        $this->signup($current, ['classroom_id' => $classroom->id]);
        $this->signup($current, ['classroom_id' => $classroom->id]);

        $this->followingRedirects()
            ->put(route('panel.classrooms.update', $classroom), ['number' => '1.19C', 'capacity' => '1'])
            ->assertOk()
            ->assertSee('al 2 plaatsen bezet, meer dan de capaciteit van 1.');

        $this->assertSame(1, $classroom->refresh()->capacity);
        $this->assertSame(2, $classroom->signups()->count());
    }

    public function test_no_warning_when_the_current_occupancy_still_fits(): void
    {
        $old = Event::factory()->create();
        $current = $this->activeEvent();
        $classroom = Classroom::factory()->create(['capacity' => 10]);
        $this->signup($old, ['classroom_id' => $classroom->id]);
        $this->signup($old, ['classroom_id' => $classroom->id]);
        $this->signup($current, ['classroom_id' => $classroom->id]);

        $this->put(route('panel.classrooms.update', $classroom), ['number' => $classroom->number, 'capacity' => '1'])
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');
    }

    public function test_an_unused_classroom_can_be_deleted(): void
    {
        $classroom = Classroom::factory()->create();

        $this->delete(route('panel.classrooms.destroy', $classroom))
            ->assertRedirect(route('panel.classrooms.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($classroom);
    }

    public function test_a_classroom_used_by_any_edition_cannot_be_deleted(): void
    {
        $old = Event::factory()->create();
        $this->activeEvent();
        $classroom = Classroom::factory()->create(['number' => '1.19C']);
        $signup = $this->signup($old, ['classroom_id' => $classroom->id]);

        $this->delete(route('panel.classrooms.destroy', $classroom))
            ->assertRedirect(route('panel.classrooms.index'))
            ->assertSessionHas('error', 'Klaslokaal 1.19C heeft inschrijvingen en kan daarom niet worden verwijderd.');

        $this->assertModelExists($classroom);
        $this->assertSame($classroom->id, $signup->refresh()->classroom_id);
    }

    public function test_an_unknown_classroom_is_a_404(): void
    {
        $this->get(route('panel.classrooms.edit', 999))->assertNotFound();
        $this->put(route('panel.classrooms.update', 999), ['number' => '1', 'capacity' => 1])->assertNotFound();
        $this->delete(route('panel.classrooms.destroy', 999))->assertNotFound();
    }

    public function test_numbers_are_escaped(): void
    {
        $classroom = Classroom::factory()->create(['number' => '<i>1</i>']);

        foreach ([route('panel.classrooms.index'), route('panel.classrooms.edit', $classroom)] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('<i>1</i>', false)
                ->assertSee('&lt;i&gt;1&lt;/i&gt;', false);
        }
    }

    public function test_the_overview_query_count_does_not_grow_with_the_classrooms(): void
    {
        $event = $this->activeEvent();
        $this->signup($event);
        $one = $this->queriesForOverview();

        for ($i = 0; $i < 4; $i++) {
            $this->signup($event);
        }

        $this->assertSame($one, $this->queriesForOverview());
    }

    /** Runs the callback once, right before the first query of this kind on the classrooms. */
    private function justBefore(string $start, callable $callback): void
    {
        $done = false;

        DB::beforeExecuting(function (string $query) use ($start, $callback, &$done): void {
            if (! $done && str_starts_with($query, $start) && str_contains($query, 'classrooms')) {
                $done = true;
                $callback();
            }
        });
    }

    private function queriesForOverview(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('panel.classrooms.index'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
