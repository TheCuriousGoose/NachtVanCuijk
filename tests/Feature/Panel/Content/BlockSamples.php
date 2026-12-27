<?php

namespace Tests\Feature\Panel\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use App\Models\Sponsor;
use App\Models\TimelineItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ViewErrorBag;

/**
 * Every block component in its branches, with fixed content, so that the public HTML can be
 * compared with what it was. Nothing is read from a database.
 */
final class BlockSamples
{
    private const PHOTO = 'images/home/welcome-1400.jpg';

    private const WIDE = 'images/home/logo.png';

    /** @return array<string, string> the HTML per sample of one block type */
    public static function render(BlockType $type): array
    {
        // What the web middleware and .env would otherwise decide.
        view()->share('errors', new ViewErrorBag);
        config(['services.recaptcha.site_key' => null]);
        $html = [];

        foreach (self::samples($type) as $name => $sample) {
            $html[$name] = self::component($type, $sample);
        }

        return $html;
    }

    /** One file with all samples of a type, with the address of the site left out. */
    public static function document(BlockType $type): string
    {
        $document = '';

        foreach (self::render($type) as $name => $html) {
            $document .= "=== {$name}\n{$html}\n";
        }

        return str_replace([rtrim(asset(''), '/'), rtrim(url('/'), '/'), "\r\n"], ['ROOT', 'ROOT', "\n"], $document);
    }

    /** @param  array<string, mixed>  $sample */
    private static function component(BlockType $type, array $sample): string
    {
        $data = ($sample['data'] ?? []) + [
            'daysLeft' => 12,
            'games' => collect(),
            'classrooms' => collect(),
            'signupCount' => 0,
            'sponsors' => collect(),
            'timelineItems' => collect(),
            'preview' => false,
        ];

        return Blade::render(
            '<x-dynamic-component :component="$component" :block="$block" :event="$event" :data="$data" :page="$page" :heading="$heading" :reverse="$reverse" />',
            [
                'component' => 'blocks.'.$type->value,
                'block' => self::block($type, $sample['block'] ?? [], $sample['items'] ?? []),
                'event' => array_key_exists('event', $sample) ? $sample['event'] : self::event(),
                'data' => $data,
                'page' => $sample['page'] ?? 'home',
                'heading' => $sample['heading'] ?? 'h2',
                'reverse' => $sample['reverse'] ?? false,
            ],
        );
    }

    /** @param  array<string, mixed>  $attributes */
    private static function event(array $attributes = []): Event
    {
        return (new Event)->forceFill($attributes + [
            'name' => 'Nacht van Cuijk',
            'starts_at' => '2027-03-05 17:00:00',
            'snack_car_price' => '7.50',
            'signups_open' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $items
     */
    private static function block(BlockType $type, array $attributes, array $items): EventBlock
    {
        $block = new EventBlock($attributes + ['type' => $type, 'page' => 'home', 'position' => 1]);
        $block->setRelation('items', new Collection(array_map(
            fn (array $item) => new EventBlockItem($item + ['position' => 1]),
            $items,
        )));

        return $block;
    }

    /** @return array<string, mixed> */
    private static function words(array $attributes = []): array
    {
        return $attributes + [
            'title' => 'Kop <b> & "{datum}"',
            'body' => "Tekst over **{tijd}** in {locatie}.\n\n[Meer](/over-ons) <script>x</script> {onbekend}",
            'button_label' => 'Doe mee op {datum}',
            'button_url' => '/inschrijven',
        ];
    }

    /** @return array<string, mixed> */
    private static function photo(string $path = self::PHOTO, string $alt = 'Een "foto"'): array
    {
        return ['image_path' => $path, 'image_alt' => $alt, 'image_focus' => ImageFocus::Top->value];
    }

    /** @return array<string, array<string, mixed>> */
    private static function samples(BlockType $type): array
    {
        return match ($type) {
            BlockType::Hero => [
                'home' => ['block' => self::words(self::photo()), 'heading' => 'h1'],
                'about' => ['block' => self::words(self::photo() + ['button_url' => 'https://example.test/x']), 'page' => 'about', 'heading' => 'h1'],
                'closed' => ['block' => self::words(), 'event' => self::event(['signups_open' => false]), 'data' => ['daysLeft' => 1]],
                'today' => ['block' => ['title' => null], 'data' => ['daysLeft' => 0]],
                'no edition' => ['block' => self::words(['button_label' => null]), 'event' => null, 'data' => ['daysLeft' => null]],
                'passed' => ['block' => self::words(['body' => null, 'button_url' => null]), 'data' => ['daysLeft' => -3]],
            ],
            BlockType::Facts => [
                'titled' => ['block' => ['title' => 'Kort'], 'items' => [['title' => '{tijd}', 'body' => 'start'], ['title' => '100+', 'body' => null], ['title' => null, 'body' => null], ['title' => null, 'body' => 'alleen {datum}']]],
                'untitled' => ['items' => [['title' => '2 keer', 'body' => 'per jaar']]],
                'empty' => ['block' => ['title' => 'Kort'], 'items' => [['title' => null, 'body' => null]]],
            ],
            BlockType::TextImage => [
                'photo' => ['block' => self::words(self::photo())],
                'reverse' => ['block' => self::words(self::photo()), 'reverse' => true, 'heading' => 'h1'],
                'logo' => ['block' => self::words(self::photo(self::WIDE)), 'reverse' => true],
                'plain' => ['block' => self::words(['button_url' => 'https://example.test/x'])],
                'missing photo' => ['block' => self::words(self::photo('images/home/nergens.jpg'))],
                'only title' => ['block' => ['title' => 'Alleen']],
                'empty' => ['block' => []],
            ],
            BlockType::Steps => [
                'titled' => ['block' => self::words(), 'items' => [['title' => 'Een', 'body' => '{frietkar}', 'icon' => BlockIcon::Fries->value], ['title' => 'Twee', 'body' => null], ['title' => null, 'body' => null]]],
                'untitled' => ['items' => [['title' => null, 'body' => 'Tekst']]],
                'empty' => ['block' => self::words()],
            ],
            BlockType::Competitions => [
                'games' => ['block' => self::words(), 'data' => ['games' => collect([new CompetitionGame(['title' => 'Rocket <League>', 'image_path' => 'images/games/a.png'])])]],
                'untitled' => ['data' => ['games' => collect([new CompetitionGame(['title' => 'A', 'image_path' => 'images/games/a.png'])])]],
                'none' => ['block' => self::words()],
            ],
            BlockType::Photos => [
                'none' => ['block' => ['title' => 'Kijk'], 'items' => [self::photo('images/home/nergens.jpg')]],
                'one' => ['block' => ['title' => 'Kijk'], 'items' => [self::photo() + ['title' => 'Bij {locatie}']]],
                'two' => ['items' => [self::photo(), self::photo() + ['title' => 'Twee']]],
                'three' => ['items' => [self::photo(), self::photo('images/home/nergens.jpg'), self::photo() + ['title' => 'B'], self::photo()]],
            ],
            BlockType::Places => [
                'free' => ['block' => self::words(), 'data' => ['classrooms' => self::rooms([['A1', 10, 3], ['A2', 8, 8]])]],
                'one room' => ['data' => ['classrooms' => self::rooms([['A1', 10, 0]])]],
                'full' => ['block' => self::words(), 'data' => ['classrooms' => self::rooms([['A1', 2, 2]])]],
                'none' => [],
            ],
            BlockType::CallToAction => [
                'quiet' => ['block' => self::words(self::photo()), 'items' => [['title' => 'Druk', 'body' => 'Heel druk']], 'data' => ['signupCount' => 10]],
                'busy' => ['block' => self::words(self::photo()), 'items' => [['title' => 'Druk {datum}', 'body' => 'Heel druk']], 'data' => ['signupCount' => 60]],
                'busy without words' => ['block' => self::words(), 'items' => [['title' => null, 'body' => null]], 'data' => ['signupCount' => 60]],
                'plain' => ['block' => ['title' => 'Alleen']],
                'closed' => ['block' => self::words(), 'event' => self::event(['signups_open' => false])],
                'empty' => ['block' => []],
            ],
            BlockType::Columns => [
                'titled' => ['block' => ['title' => 'Samen'], 'items' => [
                    ['title' => 'Logo', 'body' => 'Tekst', 'link_label' => 'Lees', 'link_url' => '/make-a-wish'] + self::photo(self::WIDE, ''),
                    ['title' => 'Foto', 'body' => null, 'link_label' => 'Weg', 'link_url' => 'https://discord.gg/x'] + self::photo(),
                    ['title' => null, 'body' => 'Alleen tekst'],
                    ['title' => null, 'body' => null],
                ]],
                'untitled' => ['items' => [['title' => 'Kolom', 'body' => '{adres}']]],
                'empty' => ['block' => ['title' => 'Samen'], 'items' => [['title' => null]]],
            ],
            BlockType::Sponsors => [
                'some' => ['block' => self::words(), 'data' => ['sponsors' => collect([
                    new Sponsor(['name' => 'Een', 'logo_path' => 'images/sponsors/a.png', 'website_url' => 'https://example.test']),
                    new Sponsor(['name' => 'Twee', 'logo_path' => 'images/sponsors/b.png']),
                ])]],
                'untitled' => ['data' => ['sponsors' => collect([new Sponsor(['name' => 'Een', 'logo_path' => 'images/sponsors/a.png'])])]],
                'none' => ['block' => self::words()],
            ],
            BlockType::Timeline => [
                'some' => ['block' => self::words(), 'data' => ['timelineItems' => collect([new TimelineItem(['title' => 'Begin', 'happened_on' => '2009-05-01', 'description' => 'Zo'])])]],
                'untitled' => ['data' => ['timelineItems' => collect([new TimelineItem(['title' => 'Begin', 'happened_on' => '2009-05-01'])])]],
                'none' => ['block' => self::words()],
            ],
            BlockType::ContactForm => [
                'full' => ['block' => self::words(['button_url' => null]), 'page' => 'contact', 'heading' => 'h1'],
                'preview' => ['block' => ['title' => 'Contact'], 'page' => 'contact', 'data' => ['preview' => true]],
                'empty' => ['block' => [], 'page' => 'contact'],
            ],
        };
    }

    /** @param  list<array{string, int, int}>  $rooms number, capacity, taken */
    private static function rooms(array $rooms): \Illuminate\Support\Collection
    {
        return collect($rooms)->map(fn (array $room) => (new Classroom)->forceFill(['number' => $room[0], 'capacity' => $room[1], 'signups_count' => $room[2]]));
    }
}
