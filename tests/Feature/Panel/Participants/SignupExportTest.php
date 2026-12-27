<?php

namespace Tests\Feature\Panel\Participants;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Panel\PanelTestCase;

class SignupExportTest extends PanelTestCase
{
    /** @return list<list<string>> */
    private function csv(array $query = []): array
    {
        $response = $this->actingAs($this->panelUser())->get(route('panel.signups.export', $query))->assertOk();
        $content = $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        return array_map(
            fn (string $line) => str_getcsv($line, ';', '"', ''),
            explode("\r\n", rtrim(substr($content, 3), "\r\n")),
        );
    }

    private function printed(array $query = []): TestResponse
    {
        return $this->actingAs($this->panelUser())->get(route('panel.signups.print', $query))->assertOk();
    }

    public function test_guests_get_neither_the_list_nor_the_file(): void
    {
        $this->get(route('panel.signups.export'))->assertRedirect(route('panel.login'));
        $this->get(route('panel.signups.print'))->assertRedirect(route('panel.login'));
    }

    public function test_the_file_has_every_signup_of_the_edition_sorted_by_name(): void
    {
        $event = $this->activeEvent();
        $room = Classroom::factory()->create(['number' => '1.19C']);
        $zoe = $this->signup($event, ['first_name' => 'Zoë', 'last_name' => 'Smit', 'classroom_id' => $room->id, 'student_number' => '4711', 'wants_snack_car' => true, 'is_present' => true]);
        $zoe->competitionGames()->attach(CompetitionGame::factory()->create(['title' => 'Quiz']));
        $this->signup($event, ['first_name' => 'anna', 'last_name' => 'Bos', 'is_visitor' => true, 'classroom_id' => null]);
        $this->signup(Event::factory()->create(['starts_at' => now()->subYear()]), ['first_name' => 'Vorig']);

        $rows = $this->csv();

        $this->assertSame('Voornaam', $rows[0][0]);
        $this->assertSame(['anna', 'Zoë'], array_column(array_slice($rows, 1), 0));
        $this->assertSame(['4711', 'nee', '1.19C', 'ja', 'nee', 'ja', 'Quiz'], array_slice($rows[2], 3, 7));
    }

    public function test_a_name_cannot_become_a_formula(): void
    {
        $event = $this->activeEvent();
        $this->signup($event, ['first_name' => '=1+1', 'last_name' => '  @SUM(A1)']);
        $this->signup($event, ['first_name' => '-Jan', 'last_name' => 'de;"Vries"']);

        // Databases do not agree on the order of punctuation.
        $names = array_map(fn (array $row) => array_slice($row, 0, 2), $this->csv());

        $this->assertContains(["'-Jan", 'de;"Vries"'], $names);
        $this->assertContains(["'=1+1", "'  @SUM(A1)"], $names);
    }

    public function test_the_file_and_the_list_are_not_cached(): void
    {
        $event = $this->activeEvent();

        $file = $this->actingAs($this->panelUser())->get(route('panel.signups.export'));
        $file->assertHeader('Content-Disposition', 'attachment; filename="inschrijvingen-'.$event->starts_at->format('Y-m-d').'.csv"');

        foreach ([$file, $this->printed()] as $response) {
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_the_printed_list_can_be_sorted_by_room(): void
    {
        $event = $this->activeEvent();
        $this->signup($event, ['first_name' => 'Anna', 'classroom_id' => Classroom::factory()->create(['number' => '2.01'])->id]);
        $this->signup($event, ['first_name' => 'Bram', 'classroom_id' => Classroom::factory()->create(['number' => '1.19'])->id]);

        $this->printed()->assertSeeInOrder(['Anna', 'Bram']);
        $this->printed(['sort' => 'room'])->assertSeeInOrder(['1.19 (1)', 'Bram', '2.01 (1)', 'Anna']);
    }

    public function test_an_older_edition_can_be_exported_and_a_wrong_one_is_not_found(): void
    {
        $this->activeEvent();
        $older = Event::factory()->create(['starts_at' => now()->subYear()]);
        $this->signup($older, ['first_name' => 'Vorig']);

        $this->assertSame('Vorig', $this->csv(['event' => $older->getKey()])[1][0]);
        $this->get(route('panel.signups.export', ['event' => 999999]))->assertNotFound();
        $this->get(route('panel.signups.print', ['event' => 'x']))->assertNotFound();
    }
}
