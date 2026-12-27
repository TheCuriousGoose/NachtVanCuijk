<?php

namespace Tests\Feature\Panel\Signups;

use App\Models\Classroom;
use App\Models\Event;
use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Panel\PanelTestCase;

class CheckInTest extends PanelTestCase
{
    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->event = Event::factory()->active()->create(['snack_car_price' => 7.5]);
        $this->actingAs($this->panelUser());
    }

    private function person(string $first, string $last, array $attributes = []): Signup
    {
        return $this->signup($this->event, ['first_name' => $first, 'last_name' => $last, 'wants_snack_car' => true] + $attributes);
    }

    public function test_it_lists_everyone_of_the_event_by_name_with_room_and_count(): void
    {
        $room = Classroom::factory()->create(['number' => '2.13']);
        $this->person('Zoë', 'Peters', ['is_present' => true]);
        $this->person('anna', 'Bakker', ['classroom_id' => $room->id]);
        Signup::factory()->visitor()->create(['event_id' => $this->event->id, 'first_name' => 'Karel', 'wants_snack_car' => false]);
        $this->signup(Event::factory()->create(), ['first_name' => 'Ander', 'last_name' => 'Jaar']);

        $this->get(route('panel.check-in.index'))
            ->assertOk()
            ->assertSeeInOrder(['anna Bakker', 'Lokaal 2.13', 'Karel', 'Bezoeker', 'Geen frietkar', 'Zoë Peters'])
            ->assertSee('data-check-in-count="present">1</strong> van <span data-check-in-count="total">3</span> binnen', false)
            ->assertSee('Betaald € 7,50')
            ->assertSee('data-check-in-search autofocus', false)
            ->assertDontSee('Ander Jaar');
    }

    public function test_search_without_javascript_shows_only_who_matches_every_word(): void
    {
        $jan = $this->person('Jan', 'de Vries', ['student_number' => '445566']);
        $piet = $this->person('Piet', 'de Vries', ['email' => 'piet@example.test']);

        $html = $this->get(route('panel.check-in.index', ['q' => 'jan vries']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="signup-'.$jan->id.'"[^>]*data-search="[^"]*"\s*>/', $html);
        $this->assertMatchesRegularExpression('/id="signup-'.$piet->id.'"[^>]*data-search="[^"]*"\s*hidden/', $html);

        $html = $this->get(route('panel.check-in.index', ['q' => '445566']))->getContent();
        $this->assertMatchesRegularExpression('/id="signup-'.$jan->id.'"[^>]*data-search="[^"]*"\s*>/', $html);
        $this->assertMatchesRegularExpression('/id="signup-'.$piet->id.'"[^>]*data-search="[^"]*"\s*hidden/', $html);

        $this->get(route('panel.check-in.index', ['q' => 'niemand']))->assertSee('Niemand gevonden.');
        $this->get(route('panel.check-in.index').'?q[]=a')->assertOk();
    }

    public function test_a_press_sets_the_value_and_a_second_phone_cannot_undo_it(): void
    {
        $jan = $this->person('Jan', 'Jansen');
        $url = route('panel.check-in.update', $jan);

        $this->patchJson($url, ['is_present' => '1'])
            ->assertOk()
            ->assertJson(['is_present' => true, 'changed' => true, 'message' => 'Jan Jansen is binnen.', 'counts' => ['present' => 1, 'total' => 1]]);

        $this->patchJson($url, ['is_present' => '1'])
            ->assertOk()
            ->assertJson(['is_present' => true, 'changed' => false, 'message' => 'Jan Jansen was al binnen.']);

        $this->assertTrue($jan->refresh()->is_present);
    }

    public function test_a_press_only_changes_its_own_mark(): void
    {
        $jan = $this->person('Jan', 'Jansen', ['is_present' => true]);
        $url = route('panel.check-in.update', $jan);

        $this->patchJson($url, ['has_paid_snack_car' => '1'])->assertJson(['is_present' => true, 'has_paid_snack_car' => true]);
        $this->patchJson($url, ['has_paid_snack_car' => '1'])
            ->assertJson(['changed' => false, 'message' => 'Jan Jansen had al betaald. Niet nog eens innen.']);
        $this->patchJson($url, ['is_present' => '0'])->assertJson(['is_present' => false, 'has_paid_snack_car' => true]);
    }

    public function test_a_press_needs_exactly_one_mark(): void
    {
        $jan = $this->person('Jan', 'Jansen');

        $this->patchJson(route('panel.check-in.update', $jan), [])->assertUnprocessable();
        $this->patchJson(route('panel.check-in.update', $jan), ['is_present' => '1', 'has_paid_snack_car' => '1'])->assertUnprocessable();
        $this->patchJson(route('panel.check-in.update', $jan), ['is_present' => 'ja'])->assertUnprocessable();

        $this->assertFalse($jan->refresh()->is_present);
    }

    public function test_without_javascript_a_press_returns_to_the_row_with_a_message(): void
    {
        $jan = $this->person('Jan', 'Jansen');

        $this->patch(route('panel.check-in.update', $jan), ['is_present' => '1', 'q' => 'jan'])
            ->assertRedirect(route('panel.check-in.index', ['q' => 'jan']).'#signup-'.$jan->id);

        $this->get(route('panel.check-in.index', ['q' => 'jan']))
            ->assertSee('Jan Jansen is binnen.')
            ->assertSee('aria-pressed="true" aria-label="Binnen: Jan Jansen"', false)
            ->assertDontSee('data-check-in-search autofocus', false);
    }

    public function test_other_phones_can_catch_up(): void
    {
        $jan = $this->person('Jan', 'Jansen', ['is_present' => true]);
        $piet = $this->person('Piet', 'Puk', ['has_paid_snack_car' => true]);

        $response = $this->getJson(route('panel.check-in.state'))
            ->assertOk()
            ->assertExactJson([
                'counts' => ['total' => 2, 'present' => 1, 'snack' => 2, 'paid' => 1],
                'present' => [$jan->id],
                'paid' => [$piet->id],
                'latest' => $piet->id,
            ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_after_logging_out_a_press_is_refused_and_the_screen_says_where_to_log_in(): void
    {
        $jan = $this->person('Jan', 'Jansen');
        $this->app['auth']->logout();

        $this->patchJson(route('panel.check-in.update', $jan), ['is_present' => '1'])->assertUnauthorized();
        $this->getJson(route('panel.check-in.state'))->assertUnauthorized();

        $this->patch(route('panel.check-in.update', $jan), ['is_present' => '1'], ['referer' => route('panel.check-in.index')])
            ->assertRedirect(route('panel.login'))
            ->assertSessionHas('expired');

        $this->get(route('panel.login'))->assertSee('niet opgeslagen');
        $this->assertFalse($jan->refresh()->is_present);
    }

    public function test_three_hundred_people_cost_no_extra_queries(): void
    {
        $queries = function (): int {
            $this->app->forgetScopedInstances();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('panel.check-in.index'))->assertOk();

            return count(DB::getQueryLog());
        };

        $this->person('Een', 'Persoon');
        $few = $queries();

        Signup::factory()->count(300)->create(['event_id' => $this->event->id]);

        $this->assertSame($few, $queries());
    }

    public function test_without_an_event_it_says_what_to_do(): void
    {
        $this->event->delete();

        $this->get(route('panel.check-in.index'))->assertOk()->assertSee('Maak eerst een editie.');
    }
}
