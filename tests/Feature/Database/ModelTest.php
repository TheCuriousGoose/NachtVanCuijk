<?php

namespace Tests\Feature\Database;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\HotLap;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class ModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_event_is_the_latest_active_one(): void
    {
        Event::factory()->active()->create(['starts_at' => '2022-12-15 17:00:00']);
        $current = Event::factory()->active()->create(['starts_at' => '2023-12-21 17:00:00']);
        Event::factory()->create(['starts_at' => '2024-12-19 17:00:00']);

        $this->assertTrue($current->is(Event::current()));
    }

    public function test_there_is_no_current_event_without_an_active_one(): void
    {
        Event::factory()->create();

        $this->assertNull(Event::current());
    }

    public function test_the_default_edition_is_the_active_one_else_the_latest(): void
    {
        $this->assertNull(Event::currentOrLatest());

        $latest = Event::factory()->create(['starts_at' => '2024-12-19 17:00:00']);
        $older = Event::factory()->create(['starts_at' => '2023-12-21 17:00:00']);

        $this->assertTrue($latest->is(Event::currentOrLatest()));

        $older->activate();

        $this->assertTrue($older->is(Event::currentOrLatest()));
    }

    public function test_editions_are_listed_newest_first_with_a_label(): void
    {
        $spring = Event::factory()->create(['name' => 'Lente', 'starts_at' => '2023-04-20 17:00:00']);
        $winter = Event::factory()->create(['name' => 'Winter', 'starts_at' => '2023-12-21 17:00:00']);
        $sameStart = Event::factory()->create(['name' => 'Extra', 'starts_at' => '2023-12-21 17:00:00']);

        $this->assertSame(
            [$sameStart->id, $winter->id, $spring->id],
            Event::query()->latestFirst()->pluck('id')->all(),
        );
        $this->assertSame('Winter - 21 december 2023', $winter->select_label);
    }

    public function test_signups_are_open_for_a_new_edition(): void
    {
        $event = Event::create(['name' => 'Nieuw', 'starts_at' => '2027-04-02 17:00:00']);

        $this->assertTrue($event->signups_open);
        $this->assertTrue($event->fresh()->signups_open);
        $this->assertFalse(Event::factory()->closed()->create()->fresh()->signups_open);
    }

    public function test_activating_an_edition_leaves_exactly_one_active(): void
    {
        Event::factory()->active()->count(2)->create();
        $older = Event::factory()->create(['starts_at' => '2020-12-17 17:00:00']);

        $older->activate();

        $this->assertTrue($older->is_active);
        $this->assertFalse($older->isDirty());
        $this->assertSame([$older->id], Event::where('is_active', true)->pluck('id')->all());
        $this->assertTrue($older->is(Event::current()));
    }

    public function test_a_stale_instance_can_still_be_activated(): void
    {
        $first = Event::factory()->active()->create();
        $stale = Event::find($first->id);
        Event::factory()->create()->activate();

        $stale->activate();

        $this->assertSame([$first->id], Event::where('is_active', true)->pluck('id')->all());
    }

    public function test_activating_a_deleted_edition_changes_nothing(): void
    {
        $active = Event::factory()->active()->create();
        $deleted = Event::factory()->create();
        Event::whereKey($deleted->id)->delete();

        try {
            $deleted->activate();
            $this->fail('A deleted event cannot be activated.');
        } catch (ModelNotFoundException) {
        }

        $this->assertTrue($active->is(Event::current()));
    }

    public function test_a_new_edition_starts_empty_and_the_old_one_stays_intact(): void
    {
        $old = Event::factory()->active()->create();
        $classroom = Classroom::factory()->create(['capacity' => 2]);
        $signups = Signup::factory()->count(2)->for($old)->for($classroom)->create(['is_present' => true]);
        $game = CompetitionGame::factory()->create();
        $old->competitionGames()->attach($game);
        $signups[0]->competitionGames()->attach($game);

        $new = Event::factory()->create();
        $new->activate();

        $occupancy = Classroom::withOccupancy($new)->findOrFail($classroom->id);
        $this->assertSame(0, $occupancy->signups_count);
        $this->assertFalse($occupancy->isFull());
        $this->assertTrue(Classroom::withOccupancy($old)->findOrFail($classroom->id)->isFull());
        $this->assertSame(2, $old->signups()->where('is_present', true)->count());
        $this->assertSame(0, $new->signups()->count());
        $this->assertSame(1, $signups[0]->competitionGames()->count());
        $this->assertSame([$game->id], $old->competitionGames->modelKeys());
        $this->assertSame([], $new->competitionGames->modelKeys());
    }

    public function test_editions_and_games_are_linked_both_ways(): void
    {
        $event = Event::factory()->has(CompetitionGame::factory()->count(2))->create();
        $game = $event->competitionGames()->first();

        $this->assertSame(2, $event->competitionGames()->count());
        $this->assertNotNull($game->pivot->created_at);
        $this->assertTrue($game->events->contains($event));
        $this->assertSame(0, $game->signups()->count());
    }

    public function test_event_date_and_time_are_formatted_in_dutch(): void
    {
        $event = Event::factory()->create(['starts_at' => '2023-12-21 17:00:00', 'snack_car_price' => 7.5])->fresh();

        $this->assertSame('21 december 2023', $event->formatted_date);
        $this->assertSame('17:00', $event->formatted_time);
        $this->assertSame('7.50', $event->snack_car_price);
        $this->assertFalse($event->is_active);
        $this->assertSame('3 maart 2024', Event::factory()->make(['starts_at' => '2024-03-03 09:05:00'])->formatted_date);
    }

    public function test_occupancy_counts_the_signups_of_one_event(): void
    {
        [$previous, $current] = Event::factory()->count(2)->create()->all();
        $classroom = Classroom::factory()->create(['capacity' => 2]);
        Signup::factory()->count(3)->for($previous)->for($classroom)->create();
        Signup::factory()->for($current)->for($classroom)->create();

        $loaded = Classroom::withOccupancy($current)->findOrFail($classroom->id);

        $this->assertSame(1, $loaded->signups_count);
        $this->assertFalse($loaded->isFull());

        Signup::factory()->for($current)->for($classroom)->create();

        $this->assertTrue(Classroom::withOccupancy($current)->findOrFail($classroom->id)->isFull());
        $this->assertSame(3, Classroom::withOccupancy($previous)->findOrFail($classroom->id)->signups_count);
    }

    public function test_occupancy_works_together_with_a_row_lock(): void
    {
        $event = Event::factory()->create();
        $classroom = Classroom::factory()->create(['capacity' => 0]);

        $locked = Classroom::withOccupancy($event)->lockForUpdate()->findOrFail($classroom->id);

        $this->assertTrue($locked->isFull());
    }

    public function test_is_full_requires_the_occupancy_scope(): void
    {
        $classroom = Classroom::factory()->create();

        $this->expectException(LogicException::class);

        $classroom->isFull();
    }

    public function test_signup_relations_casts_and_full_name(): void
    {
        $signup = Signup::factory()->create(['first_name' => 'Jan', 'last_name' => 'de Vries'])->fresh();
        $game = CompetitionGame::factory()->create();
        $signup->competitionGames()->attach($game);

        $this->assertSame('Jan de Vries', $signup->full_name);
        $this->assertInstanceOf(Event::class, $signup->event);
        $this->assertInstanceOf(Classroom::class, $signup->classroom);
        $this->assertFalse($signup->is_present);
        $this->assertFalse($signup->has_paid_snack_car);
        $this->assertFalse($signup->is_visitor);
        $this->assertIsBool($signup->wants_snack_car);
        $this->assertTrue($signup->classroom->signups->contains($signup));
        $this->assertNotNull($signup->competitionGames()->first()->pivot->created_at);
        $this->assertTrue($game->signups->contains($signup));
    }

    public function test_a_new_signup_reports_false_flags(): void
    {
        $signup = new Signup;

        $this->assertFalse($signup->is_visitor);
        $this->assertFalse($signup->is_present);
    }

    public function test_a_visitor_has_no_classroom(): void
    {
        $visitor = Signup::factory()->visitor()->create();

        $this->assertTrue($visitor->is_visitor);
        $this->assertNull($visitor->classroom);
    }

    public function test_users_log_in_with_their_username(): void
    {
        $user = User::factory()->create(['username' => 'admin', 'password' => 'a-long-password']);

        $this->assertTrue(Hash::check('a-long-password', $user->password));
        $this->assertFalse(Auth::attempt(['username' => 'admin', 'password' => 'wrong']));
        $this->assertTrue(Auth::attempt(['username' => 'admin', 'password' => 'a-long-password']));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_hot_laps_belong_to_one_edition(): void
    {
        [$old, $new] = Event::factory()->count(2)->create()->all();
        $lap = HotLap::factory()->for($old)->create()->fresh();

        $this->assertTrue($lap->event->is($old));
        $this->assertSame([$lap->id], $old->hotLaps->modelKeys());
        $this->assertSame(0, $new->hotLaps()->count());
    }

    public function test_timeline_items_have_a_date_and_optional_text_and_image(): void
    {
        $item = TimelineItem::factory()
            ->create(['happened_on' => '2019-12-19', 'description' => null, 'image_path' => null])
            ->fresh();

        $this->assertSame('2019-12-19', $item->happened_on->format('Y-m-d'));
        $this->assertNull($item->description);
        $this->assertNull($item->image_path);
    }

    public function test_the_other_factories_create_records(): void
    {
        $this->assertModelExists(Sponsor::factory()->create());
        $this->assertModelExists(HotLap::factory()->create());
        $this->assertModelExists(CompetitionGame::factory()->create());
    }
}
