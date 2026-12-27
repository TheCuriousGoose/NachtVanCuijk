<?php

namespace Tests\Feature\Public;

use App\Models\TimelineItem;

class AboutTimelineTest extends PublicTestCase
{
    public function test_about_page_without_timeline_items_has_no_timeline(): void
    {
        $this->get('/over-ons')
            ->assertOk()
            ->assertSee('Onze Missie')
            ->assertDontSee('Tijdlijn');
    }

    public function test_timeline_shows_the_items_oldest_first(): void
    {
        TimelineItem::factory()->create(['title' => 'Kersteditie', 'happened_on' => '2023-12-21', 'description' => null, 'image_path' => null]);
        TimelineItem::factory()->create(['title' => 'Eerste editie', 'happened_on' => '2009-03-06', 'description' => 'Met 30 gamers.', 'image_path' => 'images/timeline/1.jpg']);

        $this->get('/over-ons')
            ->assertOk()
            ->assertSee('Tijdlijn')
            ->assertSeeInOrder(['Eerste editie', 'Kersteditie'])
            ->assertSee('6 maart 2009')
            ->assertSee('Met 30 gamers.')
            ->assertSee('images/timeline/1.jpg');
    }

    public function test_timeline_text_is_escaped(): void
    {
        $script = '<script>alert(1)</script>';
        TimelineItem::factory()->create(['title' => $script, 'description' => $script]);

        $this->get('/over-ons')->assertSee($script)->assertDontSee($script, false);
    }
}
