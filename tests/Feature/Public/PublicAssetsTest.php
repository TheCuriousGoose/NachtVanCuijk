<?php

namespace Tests\Feature\Public;

use Illuminate\Support\Facades\File;

class PublicAssetsTest extends PublicTestCase
{
    public function test_game_and_sponsor_cards_offer_narrow_images(): void
    {
        $this->blade('<x-public.game-card title="Counter-Strike" image="images/CompetitionGames/csgo.png" />')
            ->assertSee('images/CompetitionGames/csgo-360.webp 360w', false)
            ->assertSee('sizes=', false);
    }

    public function test_the_share_image_is_an_opaque_picture_of_the_announced_size(): void
    {
        [$width, $height, $type] = getimagesize(public_path('images/share.jpg'));

        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$width, $height, $type]);
    }

    public function test_the_event_data_for_search_engines_holds_the_date_and_place(): void
    {
        $event = $this->currentEvent(['starts_at' => '2027-03-05 17:00:00']);

        $html = (string) $this->blade('<x-public.event-structured-data :event="$event" />', ['event' => $event]);
        preg_match('~<script type="application/ld\+json">(.*)</script>~s', $html, $found);
        $data = json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Event', $data['@type']);
        $this->assertStringStartsWith('2027-03-05T17:00:00', $data['startDate']);
        $this->assertStringStartsWith('2027-03-06T', $data['endDate']);
        $this->assertNotEmpty($data['location']);
    }

    public function test_nothing_is_loaded_from_google_fonts(): void
    {
        $files = [...File::allFiles(resource_path('views')), ...File::allFiles(resource_path('css'))];

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('~fonts\.(googleapis|gstatic)~', $file->getContents(), $file->getRelativePathname());
        }
    }

    public function test_no_bundled_picture_is_far_larger_than_it_is_shown(): void
    {
        foreach (['CompetitionGames', 'sponsors', 'textures'] as $folder) {
            foreach (File::files(public_path('images/'.$folder)) as $file) {
                $this->assertLessThan(300_000, $file->getSize(), $file->getFilename());
            }
        }
    }
}
