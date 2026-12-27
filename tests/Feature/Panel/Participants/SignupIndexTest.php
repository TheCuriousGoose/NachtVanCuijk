<?php

namespace Tests\Feature\Panel\Participants;

use App\Models\Event;
use App\Models\Signup;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Panel\PanelTestCase;

class SignupIndexTest extends PanelTestCase
{
    private function list(array $query = [])
    {
        return $this->actingAs($this->panelUser())->get(route('panel.signups.index', $query));
    }

    /** @return list<string> */
    private function firstNames(TestResponse $response): array
    {
        return $response->viewData('signups')->pluck('first_name')->all();
    }

    public function test_lists_only_signups_of_the_current_edition(): void
    {
        $current = $this->activeEvent();
        $old = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);

        $this->signup($current, ['first_name' => 'Nu']);
        $this->signup($old, ['first_name' => 'Vorig']);

        $this->assertSame(['Nu'], $this->firstNames($this->list()));
    }

    public function test_without_active_edition_the_latest_edition_is_shown(): void
    {
        $older = Event::factory()->create(['starts_at' => now()->subMonths(6), 'is_active' => false]);
        $latest = Event::factory()->create(['starts_at' => now()->addMonths(6), 'is_active' => false]);

        $this->signup($older, ['first_name' => 'Oud']);
        $this->signup($latest, ['first_name' => 'Nieuw']);

        $this->assertSame(['Nieuw'], $this->firstNames($this->list()));
    }

    public function test_an_older_edition_can_be_looked_at(): void
    {
        $current = $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear(), 'is_active' => false]);

        $this->signup($current, ['first_name' => 'Nu']);
        $this->signup($older, ['first_name' => 'Vorig']);

        $response = $this->list(['event' => $older->getKey()]);

        $this->assertSame(['Vorig'], $this->firstNames($response));
        $response->assertSee('Je bekijkt '.$older->select_label.', niet de editie waarin je werkt.')
            ->assertSee('<input type="hidden" name="event" value="'.$older->getKey().'">', false);
        $this->list()->assertDontSee('Je bekijkt ');
    }

    public function test_unknown_edition_redirects_with_a_message(): void
    {
        $this->activeEvent();

        $this->list(['event' => 999999])
            ->assertRedirect(route('panel.signups.index'))
            ->assertSessionHasErrors('filters');
    }

    public function test_page_without_any_edition_or_signups_renders(): void
    {
        $this->list()->assertOk()->assertSee('Er is nog geen editie aangemaakt.');
    }

    public function test_each_filter_on_its_own(): void
    {
        $event = $this->activeEvent();
        $visitor = $this->signup($event, ['first_name' => 'Bezoeker', 'is_visitor' => true, 'classroom_id' => null, 'wants_snack_car' => false]);
        $present = $this->signup($event, ['first_name' => 'Aanwezig', 'is_present' => true, 'wants_snack_car' => false]);
        $paid = $this->signup($event, ['first_name' => 'Betaald', 'has_paid_snack_car' => true, 'wants_snack_car' => false]);
        $snack = $this->signup($event, ['first_name' => 'Frietkar', 'wants_snack_car' => true]);
        $room = $this->signup($event, ['first_name' => 'Lokaal', 'wants_snack_car' => false]);

        $cases = [
            ['visitor' => '1', 'expected' => [$visitor]],
            ['visitor' => '0', 'expected' => [$present, $paid, $snack, $room]],
            ['present' => '1', 'expected' => [$present]],
            ['present' => '0', 'expected' => [$visitor, $paid, $snack, $room]],
            ['snack_car' => '1', 'expected' => [$snack]],
            ['snack_car_paid' => '1', 'expected' => [$paid]],
            ['snack_car_paid' => '0', 'expected' => [$visitor, $present, $snack, $room]],
            ['classroom_id' => (string) $room->classroom_id, 'expected' => [$room]],
        ];

        foreach ($cases as $case) {
            $query = array_diff_key($case, ['expected' => true]);
            $ids = $this->list($query)->viewData('signups')->pluck('id')->all();

            $this->assertEqualsCanonicalizing(
                array_map(fn (Signup $signup) => $signup->getKey(), $case['expected']),
                $ids,
                'Filter '.json_encode($query),
            );
        }
    }

    public function test_filters_can_be_combined(): void
    {
        $event = $this->activeEvent();
        $match = $this->signup($event, ['first_name' => 'Combi', 'is_present' => true, 'wants_snack_car' => true]);
        $this->signup($event, ['first_name' => 'Combi2', 'is_present' => true, 'wants_snack_car' => false]);
        $this->signup($event, ['first_name' => 'Ander', 'is_present' => false, 'wants_snack_car' => true]);

        $response = $this->list(['present' => '1', 'snack_car' => '1', 'search' => 'Combi']);

        $this->assertSame([$match->getKey()], $response->viewData('signups')->pluck('id')->all());
    }

    public function test_search_matches_first_name_last_name_and_email(): void
    {
        $event = $this->activeEvent();
        $first = $this->signup($event, ['first_name' => 'Jeroen', 'last_name' => 'Smit', 'email' => 'a@example.test']);
        $last = $this->signup($event, ['first_name' => 'Mila', 'last_name' => 'Jeroense', 'email' => 'b@example.test']);
        $mail = $this->signup($event, ['first_name' => 'Ruud', 'last_name' => 'Bos', 'email' => 'jeroen.mail@example.test']);
        $this->signup($event, ['first_name' => 'Anna', 'last_name' => 'Kok', 'email' => 'c@example.test']);

        $ids = $this->list(['search' => 'jeroen'])->viewData('signups')->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$first->getKey(), $last->getKey(), $mail->getKey()], $ids);
    }

    public function test_like_special_characters_are_matched_literally(): void
    {
        $event = $this->activeEvent();
        $underscore = $this->signup($event, ['first_name' => 'Al_ex', 'email' => 'u@example.test']);
        $percent = $this->signup($event, ['first_name' => 'Ali%ce', 'email' => 'p@example.test']);
        $bracket = $this->signup($event, ['first_name' => '[Bo]b', 'email' => 'b@example.test']);
        $this->signup($event, ['first_name' => 'Alexander', 'email' => 'x@example.test']);
        $this->signup($event, ['first_name' => 'Anna', 'email' => 'y@example.test']);

        $this->assertSame([$underscore->getKey()], $this->list(['search' => '_'])->viewData('signups')->pluck('id')->all());
        $this->assertSame([$percent->getKey()], $this->list(['search' => '%'])->viewData('signups')->pluck('id')->all());
        $this->assertSame([$bracket->getKey()], $this->list(['search' => '[bo]'])->viewData('signups')->pluck('id')->all());
        $this->assertSame([], $this->list(['search' => '%%'])->viewData('signups')->pluck('id')->all());
        $this->assertSame([], $this->list(['search' => 'A%'])->viewData('signups')->pluck('id')->all());
        $this->assertSame([], $this->list(['search' => '!'])->viewData('signups')->pluck('id')->all());
    }

    public function test_results_are_paginated_in_stable_order(): void
    {
        $event = $this->activeEvent();
        for ($i = 0; $i < 30; $i++) {
            $this->signup($event, ['first_name' => 'Gast'.$i, 'is_present' => true]);
        }
        $this->signup($event, ['first_name' => 'Afwezig', 'is_present' => false]);

        $page = $this->list(['present' => '1', 'page' => 2]);

        $page->assertOk();
        $this->assertSame(30, $page->viewData('signups')->total());
        $this->assertSame(26, $page->viewData('signups')->firstItem());
        $this->assertStringContainsString('30 inschrijvingen', $page->getContent());
    }

    public function test_extra_filters_are_open_only_when_one_is_active(): void
    {
        $this->activeEvent();
        $open = '//details[@class="signups__more"][@open]';

        $this->assertSame([], $this->xpathTexts($this->list(['search' => 'Anna']), $open));
        $this->assertCount(1, $this->xpathTexts($this->list(['present' => '0']), $open));
    }

    public function test_a_row_keeps_name_email_and_student_number(): void
    {
        $this->signup($this->activeEvent(), ['first_name' => 'Jan', 'last_name' => 'Smit', 'email' => 'jan@example.test', 'student_number' => '4711']);

        $page = $this->list();

        $this->assertSame(['Jan Smit'], $this->xpathTexts($page, '//span[@class="signups__name"]'));
        $this->assertSame(['jan@example.test'], $this->xpathTexts($page, '//span[@class="signups__email"][@title="jan@example.test"]'));
        $this->assertStringContainsString('4711', $this->xpathTexts($page, '//td[@data-label="Leerlingnummer"]')[0]);
    }

    public function test_pagination_links_keep_the_filters(): void
    {
        $event = $this->activeEvent();
        for ($i = 0; $i < 27; $i++) {
            $this->signup($event, ['first_name' => 'Anna', 'is_present' => true]);
        }

        $response = $this->list(['present' => '1', 'search' => 'Anna', 'event' => $event->getKey()]);

        $links = $this->xpathTexts($response, '//a[contains(@href, "page=2")]/@href');
        $this->assertNotEmpty($links);
        $this->assertStringContainsString('present=1', $links[0]);
        $this->assertStringContainsString('search=Anna', $links[0]);
        $this->assertStringContainsString('event='.$event->getKey(), $links[0]);
    }

    public function test_invalid_filter_values_do_not_cause_a_server_error(): void
    {
        $this->activeEvent();
        $invalid = [
            ['visitor' => 'abc'],
            ['visitor' => ['1']],
            ['present' => '2'],
            ['snack_car' => 'ja'],
            ['snack_car_paid' => ['0']],
            ['classroom_id' => 'abc'],
            ['classroom_id' => ['1']],
            ['classroom_id' => '999999'],
            ['search' => ['Anna']],
            ['search' => str_repeat('a', 101)],
            ['event' => 'abc'],
        ];

        foreach ($invalid as $query) {
            $this->list($query)
                ->assertRedirect(route('panel.signups.index'))
                ->assertSessionHasErrors('filters');
        }
    }

    public function test_names_are_escaped(): void
    {
        $event = $this->activeEvent();
        $this->signup($event, [
            'first_name' => '<script>alert(1)</script>',
            'last_name' => '<b>x</b>',
        ]);

        $response = $this->list();

        $response->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert(1)</script>', false);
        $response->assertDontSee('<b>x</b>', false);
    }

    public function test_query_count_does_not_grow_with_the_number_of_rows(): void
    {
        $event = $this->activeEvent();
        $user = $this->panelUser();
        $this->signup($event);
        $this->signup($event);

        DB::enableQueryLog();
        $this->actingAs($user)->get(route('panel.signups.index'))->assertOk();
        $fewRows = count(DB::getQueryLog());

        for ($i = 0; $i < 12; $i++) {
            $this->signup($event);
        }

        DB::flushQueryLog();
        $this->get(route('panel.signups.index'))->assertOk();
        $manyRows = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($fewRows, $manyRows);
    }

    /** @return list<string> */
    private function xpathTexts(TestResponse $response, string $query): array
    {
        $document = new \DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$response->getContent());
        libxml_clear_errors();

        $nodes = (new \DOMXPath($document))->query($query);

        return array_map(fn ($node) => trim($node->textContent ?: $node->nodeValue), iterator_to_array($nodes, false));
    }

    public function test_search_takes_several_words_and_the_student_number(): void
    {
        $event = $this->activeEvent();
        $mila = $this->signup($event, ['first_name' => 'Mila', 'last_name' => 'de Vries', 'student_number' => '2201']);
        $this->signup($event, ['first_name' => 'Mila', 'last_name' => 'Bos', 'student_number' => '2202']);

        foreach (['mila de vries', 'Vries  Mila', '2201', 'mila 2201'] as $search) {
            $this->assertSame([$mila->getKey()], $this->list(['search' => $search])->viewData('signups')->pluck('id')->all(), $search);
        }

        $this->assertSame([], $this->list(['search' => 'mila jansen'])->viewData('signups')->pluck('id')->all());
    }

    public function test_the_list_is_sorted_by_name_without_an_id_column(): void
    {
        $event = $this->activeEvent();
        $this->signup($event, ['first_name' => 'zoe', 'last_name' => 'Bos']);
        $this->signup($event, ['first_name' => 'Anna', 'last_name' => 'Smit']);
        $this->signup($event, ['first_name' => 'anna', 'last_name' => 'Kok']);

        $page = $this->list();

        $this->assertSame(['anna Kok', 'Anna Smit', 'zoe Bos'], $this->xpathTexts($page, '//span[@class="signups__name"]'));
        $this->assertSame([], $this->xpathTexts($page, '//td[@data-label="Id"]'));
        $page->assertSee('3 inschrijvingen')
            ->assertSee(route('panel.check-in.index'))
            ->assertSee(route('panel.signups.print', ['event' => $event->getKey()]))
            ->assertSee(route('panel.signups.export', ['event' => $event->getKey()]));
    }
}
