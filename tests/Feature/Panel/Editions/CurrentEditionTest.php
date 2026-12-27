<?php

namespace Tests\Feature\Panel\Editions;

use App\Models\Event;
use App\Services\Editions\CurrentEdition;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Panel\PanelTestCase;

/** Which edition is meant: on the website, and in the panel where the organiser may choose another. */
class CurrentEditionTest extends PanelTestCase
{
    private function editions(): CurrentEdition
    {
        return app(CurrentEdition::class);
    }

    /** An active edition and a later one that is still being prepared. @return array{Event, Event} */
    private function activeAndNext(): array
    {
        return [
            Event::factory()->active()->create(['name' => 'Nu', 'starts_at' => '2027-03-05 17:00:00']),
            Event::factory()->create(['name' => 'Straks', 'starts_at' => '2027-12-17 17:00:00']),
        ];
    }

    private function choose(Event $event): void
    {
        $this->post(route('panel.edition.choose'), ['edition' => $event->id, 'from' => 'panel.home'])->assertSessionHasNoErrors();
    }

    /** How often the editions themselves are read. */
    private function editionQueries(Closure $action): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $action();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/^select (top \d+ )?\* from .events./i', $query['query']) === 1)->count();
    }

    public function test_the_active_edition_is_the_latest_active_one(): void
    {
        Event::factory()->active()->create(['starts_at' => '2022-12-15 17:00:00']);
        $latest = Event::factory()->active()->create(['starts_at' => '2023-12-21 17:00:00']);
        Event::factory()->create(['starts_at' => '2024-12-19 17:00:00']);

        $this->assertTrue($latest->is($this->editions()->active()));
    }

    public function test_the_panel_falls_back_to_the_active_and_then_the_latest_edition(): void
    {
        $this->assertNull($this->editions()->active());
        $this->assertNull($this->editions()->forPanel());

        $latest = Event::factory()->create(['starts_at' => '2024-12-19 17:00:00']);
        $older = Event::factory()->create(['starts_at' => '2023-12-21 17:00:00']);

        $this->assertNull($this->editions()->active());
        $this->assertTrue($latest->is($this->editions()->forPanel()));

        $older->activate();

        $this->assertTrue($older->is($this->editions()->active()));
        $this->assertTrue($older->is($this->editions()->forPanel()));
    }

    public function test_the_editions_are_read_once(): void
    {
        [$active] = $this->activeAndNext();

        $this->assertSame(1, $this->editionQueries(function () use ($active): void {
            foreach (range(1, 3) as $time) {
                $this->assertTrue($active->is($this->editions()->active()));
                $this->editions()->forPanel();
                $this->editions()->all();
            }
        }));
    }

    /** @return array<string, array{string, bool, int}> */
    public static function screens(): array
    {
        return [
            'home page' => ['/', false, 1],
            'signup form' => ['/inschrijven', false, 1],
            // The dashboard also looks up the edition before the shown one, to compare.
            'dashboard' => ['/panel', true, 2],
        ];
    }

    #[DataProvider('screens')]
    public function test_a_page_asks_for_the_editions_once(string $url, bool $panel, int $expected): void
    {
        $this->activeAndNext();

        if ($panel) {
            $this->actingAs($this->panelUser());
        }

        // As in a real request, where nothing was read before.
        app()->forgetScopedInstances();

        $this->assertSame($expected, $this->editionQueries(fn () => $this->get($url)->assertOk()));
    }

    public function test_choosing_an_edition_changes_the_panel_and_not_the_website(): void
    {
        [$active, $next] = $this->activeAndNext();
        $this->actingAs($this->panelUser());

        $this->get('/panel')->assertOk()->assertSee('Deze staat op de website.');
        $this->choose($next);

        $this->get('/panel')->assertOk()
            ->assertSee('<option value="'.$next->id.'" selected>', false)
            ->assertSee('Deze staat niet op de website.')
            // Another edition is active, so the dashboard does not claim otherwise.
            ->assertDontSee('Er is geen actieve editie');
        $this->get(route('panel.pages.current'))->assertRedirect(route('panel.pages.index', $next));

        foreach (['panel.signups.index', 'panel.competitions.index', 'panel.classrooms.index'] as $route) {
            $this->get(route($route))->assertOk()->assertViewHas('edition', fn (Event $event) => $event->is($next));
        }

        $this->assertTrue($active->is($this->editions()->active()));
    }

    public function test_an_edition_in_the_url_or_a_filter_wins_without_changing_the_choice(): void
    {
        [$active, $next] = $this->activeAndNext();
        $this->actingAs($this->panelUser());
        $this->choose($next);

        $this->get(route('panel.signups.index', ['event' => $active->id]))->assertViewHas('edition', fn (Event $event) => $event->is($active));
        $this->get(route('panel.signups.create', ['return' => ['event' => $active->id]]))->assertViewHas('edition', fn (Event $event) => $event->is($active));
        $this->get(route('panel.pages.index', $active))->assertOk();

        $this->assertTrue($next->is($this->editions()->forPanel()));
    }

    public function test_switching_opens_the_same_screen_for_the_chosen_edition(): void
    {
        [$active, $next] = $this->activeAndNext();
        $this->actingAs($this->panelUser());
        $post = fn (string $from, ?string $page = null) => $this->from('/panel/somewhere?event='.$active->id)
            ->post(route('panel.edition.choose'), ['edition' => $next->id, 'from' => $from, 'page' => $page]);

        $post('panel.pages.index', 'contact')->assertRedirect(route('panel.pages.index', [$next, 'contact']));
        $post('panel.blocks.edit', 'about')->assertRedirect(route('panel.pages.index', [$next, 'about']));
        $post('panel.signups.index')->assertRedirect(route('panel.signups.index'));
        $post('panel.competitions.index')->assertRedirect(route('panel.competitions.index'));
        $post('panel.sponsors.index')->assertRedirect('/panel/somewhere?event='.$active->id);
    }

    public function test_the_choice_is_dropped_when_the_edition_is_deleted(): void
    {
        [$active, $next] = $this->activeAndNext();
        $this->actingAs($this->panelUser());
        $this->choose($next);

        $this->delete(route('panel.events.destroy', $next))->assertSessionHas('success');

        $this->get('/panel')->assertOk()->assertSee('<option value="'.$active->id.'" selected>', false);
        $this->assertTrue($active->is($this->editions()->forPanel()));
    }

    public function test_every_session_has_its_own_choice(): void
    {
        [$active, $next] = $this->activeAndNext();
        $this->actingAs($this->panelUser());

        $this->withSession(['panel_edition' => $next->id])->get('/panel')->assertSee('Deze staat niet op de website.');
        $this->flushSession();
        $this->actingAs($this->panelUser('other'));
        $this->get('/panel')->assertSee('<option value="'.$active->id.'" selected>', false);
    }

    public function test_only_an_existing_edition_can_be_chosen_by_someone_logged_in(): void
    {
        [, $next] = $this->activeAndNext();

        $this->post(route('panel.edition.choose'), ['edition' => $next->id])->assertRedirect(route('panel.login'));
        $this->actingAs($this->panelUser());
        $this->post(route('panel.edition.choose'), ['edition' => 9999])->assertSessionHasErrors('edition');
        $this->post(route('panel.edition.choose'), ['edition' => $next->id, 'page' => 'nonsense'])->assertSessionHasErrors('page');
    }

    public function test_a_queued_job_sees_an_edition_that_was_activated_in_the_meantime(): void
    {
        [$active, $next] = $this->activeAndNext();
        config(['queue.default' => 'database']);
        $this->assertTrue($active->is($this->editions()->active()));
        dispatch(static function (): void {
            Cache::put('seen_by_job', app(CurrentEdition::class)->active()?->getKey());
        });

        // Changed without this process noticing, as another request would.
        DB::table('events')->where('id', $active->id)->update(['is_active' => false]);
        DB::table('events')->where('id', $next->id)->update(['is_active' => true]);
        $this->artisan('queue:work', ['--stop-when-empty' => true])->assertExitCode(0);

        $this->assertSame($next->id, Cache::get('seen_by_job'));
    }

    public function test_without_any_edition_there_is_no_switcher_and_pages_ask_for_one(): void
    {
        $this->actingAs($this->panelUser());

        $this->get('/panel')->assertOk()->assertDontSee('panel-edition', false);
        $this->get(route('panel.pages.current'))
            ->assertRedirect(route('panel.events.index'))
            ->assertSessionHas('error', 'Maak eerst een editie. Daarna kun je de pagina\'s aanpassen.');
        $this->get('/')->assertOk();
    }
}
