<?php

namespace Tests\Feature\Panel\Participants;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Panel\PanelTestCase;

class SignupManagementTest extends PanelTestCase
{
    private Event $edition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->edition = $this->activeEvent();
        $this->actingAs($this->panelUser());
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Jeroen',
            'last_name' => 'Smit',
            'student_number' => '123456',
            'email' => 'jeroen@example.test',
            'visitor' => '0',
            'snack_car' => '1',
            'classroom_id' => Classroom::factory()->create(['capacity' => 10])->getKey(),
        ], $overrides);
    }

    private function fullClassroom(): Classroom
    {
        $classroom = Classroom::factory()->create(['capacity' => 1]);
        $this->signup($this->edition, ['classroom_id' => $classroom->getKey()]);

        return $classroom;
    }

    public function test_create_page_shows_the_edition_of_the_list(): void
    {
        $older = Event::factory()->create(['starts_at' => now()->subYear()]);

        $this->get(route('panel.signups.create', ['return' => ['event' => $older->getKey()]]))
            ->assertOk()
            ->assertSee('Deze inschrijving hoort bij '.$older->select_label, false)
            ->assertSee('name="return[event]" value="'.$older->getKey().'"', false);
    }

    public function test_store_adds_the_signup_to_the_chosen_edition_and_returns_with_filters(): void
    {
        $older = Event::factory()->create(['starts_at' => now()->subYear()]);

        $this->post(route('panel.signups.store'), $this->form([
            'return' => ['event' => $older->getKey(), 'search' => 'Jer'],
        ]))->assertRedirect(route('panel.signups.index', ['event' => $older->getKey(), 'search' => 'Jer']));

        $signup = Signup::query()->where('email', 'jeroen@example.test')->firstOrFail();
        $this->assertSame($older->getKey(), $signup->event_id);
        $this->assertFalse($signup->is_visitor);
        $this->assertTrue($signup->wants_snack_car);
    }

    public function test_email_is_unique_within_the_edition_ignoring_case(): void
    {
        $this->signup($this->edition, ['email' => 'Jeroen@Example.test']);

        $this->post(route('panel.signups.store'), $this->form(['email' => 'jeroen@example.TEST']))
            ->assertSessionHasErrors(['email' => 'Dit e-mailadres is al ingeschreven voor deze editie.']);

        // The same address in another edition is fine.
        $other = Event::factory()->create(['starts_at' => now()->subYear()]);
        $this->post(route('panel.signups.store'), $this->form([
            'email' => 'jeroen@example.test',
            'return' => ['event' => $other->getKey()],
        ]))->assertSessionHasNoErrors();

        $this->assertSame(1, Signup::query()->where('event_id', $this->edition->getKey())->count());
    }

    public function test_participant_needs_a_classroom_and_visitor_gets_none(): void
    {
        $this->post(route('panel.signups.store'), $this->form(['classroom_id' => null]))
            ->assertSessionHasErrors('classroom_id');

        $this->post(route('panel.signups.store'), $this->form([
            'email' => 'bezoeker@example.test',
            'visitor' => '1',
            'classroom_id' => Classroom::factory()->create()->getKey(),
        ]))->assertSessionHasNoErrors();

        $this->assertNull(Signup::query()->where('email', 'bezoeker@example.test')->value('classroom_id'));
        $this->assertTrue((bool) Signup::query()->where('email', 'bezoeker@example.test')->value('is_visitor'));
    }

    public function test_full_classroom_is_refused_unless_staff_overrides(): void
    {
        $full = $this->fullClassroom();

        $this->post(route('panel.signups.store'), $this->form(['classroom_id' => $full->getKey()]))
            ->assertSessionHasErrors('classroom_id');
        $this->assertFalse(Signup::query()->where('email', 'jeroen@example.test')->exists());

        $this->post(route('panel.signups.store'), $this->form([
            'classroom_id' => $full->getKey(),
            'override_full' => '1',
        ]))->assertSessionHasNoErrors();

        $this->assertSame($full->getKey(), Signup::query()->where('email', 'jeroen@example.test')->value('classroom_id'));
    }

    public function test_store_with_other_fields_and_invalid_values_is_rejected(): void
    {
        $this->post(route('panel.signups.store'), $this->form(['first_name' => '', 'snack_car' => 'ja']))
            ->assertSessionHasErrors(['first_name', 'snack_car']);

        $this->post(route('panel.signups.store'), $this->form(['first_name' => "Jan\nHack"]))
            ->assertSessionHasErrors('first_name');
    }

    public function test_edit_page_shows_the_signup_and_names_are_escaped(): void
    {
        $signup = $this->signup($this->edition, ['first_name' => '<script>alert(1)</script>']);

        $response = $this->get(route('panel.signups.edit', $signup))->assertOk();

        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_save_with_put_updates_every_field(): void
    {
        $signup = $this->signup($this->edition, ['is_present' => false, 'has_paid_snack_car' => false]);
        $classroom = Classroom::factory()->create(['capacity' => 5]);

        $this->put(route('panel.signups.save', $signup), $this->form([
            'email' => 'nieuw@example.test',
            'classroom_id' => $classroom->getKey(),
            'is_present' => '1',
            'has_paid_snack_car' => '1',
            'return' => ['event' => $this->edition->getKey()],
        ]))->assertRedirect(route('panel.signups.index', ['event' => $this->edition->getKey()]));

        $signup->refresh();
        $this->assertSame('nieuw@example.test', $signup->email);
        $this->assertSame($classroom->getKey(), $signup->classroom_id);
        $this->assertTrue($signup->is_present);
        $this->assertTrue($signup->has_paid_snack_car);
    }

    public function test_save_keeps_the_own_email_and_refuses_another_in_the_edition(): void
    {
        $signup = $this->signup($this->edition, ['email' => 'eigen@example.test']);
        $this->signup($this->edition, ['email' => 'ander@example.test']);

        $this->put(route('panel.signups.save', $signup), $this->form(['email' => 'EIGEN@example.test']))
            ->assertSessionHasNoErrors();

        $this->put(route('panel.signups.save', $signup), $this->form(['email' => 'ANDER@example.test']))
            ->assertSessionHasErrors('email');
    }

    public function test_save_refuses_a_full_classroom_but_keeps_the_current_one(): void
    {
        $full = $this->fullClassroom();
        $mine = Classroom::factory()->create(['capacity' => 1]);
        $signup = $this->signup($this->edition, ['classroom_id' => $mine->getKey()]);

        // Keeping the own classroom takes no new place.
        $this->put(route('panel.signups.save', $signup), $this->form(['classroom_id' => $mine->getKey()]))
            ->assertSessionHasNoErrors();

        $this->put(route('panel.signups.save', $signup), $this->form(['classroom_id' => $full->getKey()]))
            ->assertSessionHasErrors('classroom_id');
        $this->assertSame($mine->getKey(), $signup->fresh()->classroom_id);
    }

    public function test_save_as_visitor_clears_the_classroom(): void
    {
        $signup = $this->signup($this->edition);

        $this->put(route('panel.signups.save', $signup), $this->form(['visitor' => '1']))
            ->assertSessionHasNoErrors();

        $this->assertNull($signup->fresh()->classroom_id);
        $this->assertTrue($signup->fresh()->is_visitor);
    }

    public function test_patch_still_only_toggles_present_and_paid(): void
    {
        $signup = $this->signup($this->edition, ['first_name' => 'Origineel', 'is_present' => false]);

        $this->patchJson(route('panel.signups.update', $signup), ['is_present' => true])->assertOk();
        $this->patchJson(route('panel.signups.update', $signup), ['first_name' => 'Hack'])->assertUnprocessable();

        $this->assertTrue($signup->fresh()->is_present);
        $this->assertSame('Origineel', $signup->fresh()->first_name);
    }

    public function test_delete_removes_the_signup_and_its_competition_entries(): void
    {
        $signup = $this->signup($this->edition);
        $game = CompetitionGame::factory()->create();
        $signup->competitionGames()->attach($game);

        $this->delete(route('panel.signups.destroy', ['signup' => $signup, 'return' => ['search' => 'Jer']]))
            ->assertRedirect(route('panel.signups.index', ['search' => 'Jer']));

        $this->assertNull(Signup::query()->find($signup->getKey()));
        $this->assertSame(0, DB::table('competition_game_signup')->where('signup_id', $signup->getKey())->count());
    }

    public function test_delete_page_names_the_person_and_the_competition_entries(): void
    {
        $signup = $this->signup($this->edition, ['first_name' => 'Mila', 'last_name' => 'Bos']);

        $this->get(route('panel.signups.edit', $signup))
            ->assertSee('De inschrijving van Mila Bos wordt verwijderd, met de competitie-inschrijvingen. Ook naam en e-mailadres bij verzonden mailings worden gewist.', false);
    }

    public function test_return_filters_are_validated_and_no_free_redirect_is_followed(): void
    {
        $signup = $this->signup($this->edition);

        $this->put(route('panel.signups.save', $signup), $this->form([
            'return' => ['visitor' => 'abc'],
        ]))->assertSessionHasErrors();

        $this->put(route('panel.signups.save', $signup).'?redirect=https://example.test', $this->form())
            ->assertRedirect(route('panel.signups.index'));
    }

    public function test_guests_are_sent_to_login(): void
    {
        auth()->logout();
        $signup = $this->signup($this->edition);

        $this->get(route('panel.signups.create'))->assertRedirect(route('panel.login'));
        $this->post(route('panel.signups.store'), [])->assertRedirect(route('panel.login'));
        $this->get(route('panel.signups.edit', $signup))->assertRedirect(route('panel.login'));
        $this->put(route('panel.signups.save', $signup), [])->assertRedirect(route('panel.login'));
        $this->delete(route('panel.signups.destroy', $signup))->assertRedirect(route('panel.login'));
        $this->assertNotNull(Signup::query()->find($signup->getKey()));
    }

    public function test_the_games_of_a_signup_can_be_set_and_cleared(): void
    {
        [$quiz, $race] = CompetitionGame::factory()->count(2)->create();
        $this->edition->competitionGames()->attach([$quiz->getKey(), $race->getKey()]);
        $signup = $this->signup($this->edition);

        $this->get(route('panel.signups.edit', $signup))->assertSee('name="games[]"', false);

        $this->put(route('panel.signups.save', $signup), $this->form(['games' => [(string) $race->getKey()]]))->assertSessionHasNoErrors();
        $this->assertSame([$race->getKey()], $signup->competitionGames()->pluck('competition_games.id')->all());

        $this->put(route('panel.signups.save', $signup), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(1, $signup->competitionGames()->count());

        $this->put(route('panel.signups.save', $signup), $this->form(['games' => '']))->assertSessionHasNoErrors();
        $this->assertSame(0, $signup->competitionGames()->count());
    }

    public function test_a_game_of_another_edition_cannot_be_picked(): void
    {
        $foreign = CompetitionGame::factory()->create();
        Event::factory()->create(['starts_at' => now()->subYear()])->competitionGames()->attach($foreign);

        $this->post(route('panel.signups.store'), $this->form(['games' => [(string) $foreign->getKey()]]))
            ->assertSessionHasErrors(['games.0' => 'Deze game hoort niet bij deze editie.']);

        $this->assertSame(0, Signup::query()->count());
    }
}
