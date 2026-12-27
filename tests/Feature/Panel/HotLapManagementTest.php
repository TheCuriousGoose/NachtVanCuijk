<?php

namespace Tests\Feature\Panel;

use App\Models\Event;
use App\Models\HotLap;

class HotLapManagementTest extends PanelTestCase
{
    private function lap(Event $event, string $name, int $ms): HotLap
    {
        return HotLap::query()->create(['event_id' => $event->getKey(), 'name' => $name, 'lap_time_ms' => $ms]);
    }

    public function test_list_shows_the_current_edition_fastest_first_with_positions(): void
    {
        $event = $this->activeEvent();
        $this->lap($event, 'Langzaam', 90000);
        $this->lap($event, 'Snel', 76330);
        $this->lap(Event::factory()->create(['starts_at' => now()->subYear()]), 'Vorig jaar', 10);

        $response = $this->actingAs($this->panelUser())->get(route('panel.hot-laps.index'))->assertOk();

        $this->assertSame(['Snel', 'Langzaam'], $response->viewData('hotLaps')->pluck('name')->all());
        $response->assertSee('1:16.330');
    }

    public function test_an_older_edition_can_be_chosen_and_unknown_is_refused(): void
    {
        $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear()]);
        $this->lap($older, 'Oud', 60000);
        $user = $this->panelUser();

        $this->actingAs($user)->get(route('panel.hot-laps.index', ['event' => $older->getKey()]))
            ->assertOk()
            ->assertSee('<option value="'.$older->getKey().'" selected>', false);

        $this->actingAs($user)->get(route('panel.hot-laps.index', ['event' => 999999]))
            ->assertRedirect(route('panel.hot-laps.index'))
            ->assertSessionHasErrors('filters');
    }

    public function test_page_without_edition_renders(): void
    {
        $this->actingAs($this->panelUser())->get(route('panel.hot-laps.index'))
            ->assertOk()
            ->assertSee('Er is nog geen editie aangemaakt.')
            ->assertSee('Er zijn nog geen rondetijden voor deze editie.');
    }

    public function test_add_stores_the_lap_for_the_chosen_edition(): void
    {
        $event = $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear()]);

        $this->actingAs($this->panelUser())
            ->post(route('panel.hot-laps.store'), ['name' => 'Anna', 'time' => '1:16.33', 'event' => $older->getKey()])
            ->assertRedirect(route('panel.hot-laps.index', ['event' => $older->getKey()]))
            ->assertSessionHas('success');

        $lap = HotLap::query()->where('name', 'Anna')->firstOrFail();
        $this->assertSame($older->getKey(), $lap->event_id);
        $this->assertSame(76330, $lap->lap_time_ms);
        $this->assertNotSame($event->getKey(), $lap->event_id);
    }

    public function test_invalid_time_gets_the_dutch_message(): void
    {
        $event = $this->activeEvent();

        $this->actingAs($this->panelUser())
            ->post(route('panel.hot-laps.store'), ['name' => 'Anna', 'time' => '76 seconden', 'event' => $event->getKey()])
            ->assertSessionHasErrors(['time' => 'Voer de rondetijd in als m:ss:ms, bijvoorbeeld 1:16:330.']);

        $this->assertSame(0, HotLap::query()->count());
    }

    public function test_add_without_edition_is_refused(): void
    {
        $this->actingAs($this->panelUser())
            ->post(route('panel.hot-laps.store'), ['name' => 'Anna', 'time' => '1:16.330', 'event' => 999999])
            ->assertSessionHasErrors('event');
    }

    public function test_edit_updates_name_and_time(): void
    {
        $event = $this->activeEvent();
        $lap = $this->lap($event, 'Oud', 60000);

        $this->actingAs($this->panelUser())
            ->put(route('panel.hot-laps.update', $lap), ['name' => 'Nieuw', 'time' => '0:59.5'])
            ->assertRedirect(route('panel.hot-laps.index', ['event' => $event->getKey()]));

        $this->assertSame(['Nieuw', 59500], [$lap->fresh()->name, $lap->fresh()->lap_time_ms]);
    }

    public function test_edit_rejects_an_invalid_time(): void
    {
        $lap = $this->lap($this->activeEvent(), 'Oud', 60000);

        $this->actingAs($this->panelUser())
            ->put(route('panel.hot-laps.update', $lap), ['name' => 'Oud', 'time' => '1:77.000'])
            ->assertSessionHasErrors('time');

        $this->assertSame(60000, $lap->fresh()->lap_time_ms);
    }

    public function test_delete_removes_the_lap_and_returns_to_its_edition(): void
    {
        $event = $this->activeEvent();
        $lap = $this->lap($event, 'Weg', 60000);

        $this->actingAs($this->panelUser())
            ->delete(route('panel.hot-laps.destroy', $lap))
            ->assertRedirect(route('panel.hot-laps.index', ['event' => $event->getKey()]));

        $this->assertNull(HotLap::query()->find($lap->getKey()));
    }

    public function test_delete_dialog_names_the_person(): void
    {
        $event = $this->activeEvent();
        $lap = $this->lap($event, 'Jeroen', 60000);

        $this->actingAs($this->panelUser())
            ->get(route('panel.hot-laps.index'))
            ->assertSee('De tijd van Jeroen wordt verwijderd.', false);
    }

    public function test_names_are_escaped(): void
    {
        $event = $this->activeEvent();
        $this->lap($event, '<script>alert(1)</script>', 60000);

        $response = $this->actingAs($this->panelUser())->get(route('panel.hot-laps.index'));

        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $event = $this->activeEvent();
        $lap = $this->lap($event, 'Gast', 60000);

        $this->get(route('panel.hot-laps.index'))->assertRedirect(route('panel.login'));
        $this->get(route('panel.hot-laps.create'))->assertRedirect(route('panel.login'));
        $this->post(route('panel.hot-laps.store'), [])->assertRedirect(route('panel.login'));
        $this->get(route('panel.hot-laps.edit', $lap))->assertRedirect(route('panel.login'));
        $this->put(route('panel.hot-laps.update', $lap), [])->assertRedirect(route('panel.login'));
        $this->delete(route('panel.hot-laps.destroy', $lap))->assertRedirect(route('panel.login'));
        $this->assertNotNull(HotLap::query()->find($lap->getKey()));
    }
}
