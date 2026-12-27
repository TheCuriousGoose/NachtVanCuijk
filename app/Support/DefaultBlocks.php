<?php

namespace App\Support;

use App\Enums\BlockIcon;
use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * The standard content of the pages. New editions can start from it, and without any edition the
 * site shows it. Dates, times, price and address are placeholders (see EditionText).
 */
final class DefaultBlocks
{
    private const IMAGES = 'images/home/';

    /** @return Collection<int, EventBlock> Unsaved blocks of a page, each with its items loaded. */
    public static function for(BlockPage $page): Collection
    {
        $definitions = match ($page) {
            BlockPage::Home => self::home(),
            BlockPage::About => self::about(),
            BlockPage::Charity => self::charity(),
            BlockPage::Contact => self::contact(),
        };

        $blocks = [];

        foreach ($definitions as $index => $definition) {
            $items = $definition['items'] ?? [];
            unset($definition['items']);

            $block = new EventBlock($definition + ['page' => $page, 'position' => $index + 1, 'is_visible' => true]);
            $block->setRelation('items', new Collection(array_map(
                fn (array $item, int $position) => new EventBlockItem($item + ['position' => $position + 1]),
                $items,
                array_keys($items),
            )));
            $blocks[] = $block;
        }

        return new Collection($blocks);
    }

    /** @return array<string, mixed> */
    private static function photo(string $file, ?string $alt = null): array
    {
        return ['image_path' => self::IMAGES.$file, 'image_alt' => $alt, 'image_focus' => ImageFocus::Center];
    }

    /** @return list<array<string, mixed>> */
    private static function home(): array
    {
        return [
            [
                'type' => BlockType::Hero,
                'title' => 'Nacht van Cuijk',
                'body' => 'Voor en door studenten',
                'button_label' => 'Inschrijven',
                'button_url' => '/inschrijven',
                ...self::photo('hero-2200.jpg', 'Een gamer met koptelefoon voor een scherm in een donkere zaal'),
            ],
            [
                'type' => BlockType::Facts,
                'items' => [
                    ['title' => '{tijd} t/m {eindtijd}', 'body' => 'de hele nacht gamen'],
                    ['title' => '100+', 'body' => 'gamers in de school'],
                    ['title' => '2 keer', 'body' => 'per jaar'],
                    ['title' => '2009', 'body' => 'de allereerste editie'],
                ],
            ],
            [
                'type' => BlockType::TextImage,
                'title' => 'Bij ons is iedereen welkom',
                'body' => "Of je nu een doorgewinterde professional bent of gewoon op zoek bent naar plezier. De Nacht van Cuijk wordt georganiseerd door en voor leerlingen van het Koning Willem 1 College in Cuijk.\n\nSamen met 100+ man kan je gamen van **{tijd} t/m {eindtijd}** met tussendoor leuke competities waar prijzen bij te halen zijn.",
                'button_label' => 'Over ons',
                'button_url' => '/over-ons',
                ...self::photo('welcome-1400.jpg', 'Twee gamers met controllers, vrienden kijken mee'),
            ],
            [
                'type' => BlockType::Steps,
                'title' => 'Zo doe je mee',
                'items' => [
                    ['title' => 'Schrijf je in', 'body' => 'Vul je gegevens in en geef door of je mee-eet bij de frietkar ({frietkar}).', 'icon' => BlockIcon::Fries],
                    ['title' => 'Kies je plek', 'body' => 'Kies het lokaal waar je de hele nacht zit, bij je vrienden.', 'icon' => BlockIcon::Headset],
                    ['title' => 'Speel mee', 'body' => 'Meld je met hetzelfde e-mailadres aan voor de competities.', 'icon' => BlockIcon::Controller],
                    ['title' => 'Game tot {eindtijd}', 'body' => 'Vanaf {tijd} ben je welkom op de {adres}.', 'icon' => BlockIcon::Can],
                ],
            ],
            [
                'type' => BlockType::Competitions,
                'title' => 'Competities',
                'body' => 'Tussendoor zijn er leuke competities waar prijzen bij te halen zijn.',
            ],
            [
                'type' => BlockType::Photos,
                'title' => 'Een nacht op school',
                'items' => [
                    self::photo('room-1500.jpg', 'Gamers achter hun schermen in een lokaal vol kabels'),
                    self::photo('table-1400.jpg', 'Samen aan een lange tafel met koffie en spellen'),
                    self::photo('focus-1400.jpg', 'Een rij gamers in rode shirts achter hun pc'),
                ],
            ],
            [
                'type' => BlockType::Places,
                'title' => 'Er is nog plek',
                'button_label' => 'Kies je plek',
                'button_url' => '/inschrijven',
            ],
            [
                'type' => BlockType::CallToAction,
                'title' => 'Word jij 1 van de nachtbrakers?',
                'body' => 'De eerste paar aanmeldingen stromen al binnen! Meld je snel aan!',
                'button_label' => 'Inschrijven',
                'button_url' => '/inschrijven',
                ...self::photo('night-2000.jpg'),
                'items' => [[
                    'title' => 'De aanmeldingen gaan al hard!',
                    'body' => 'We zijn hard op weg naar de 80 en voor de 80ste inschrijving hebben wij iets leuks klaar staan. Meld je snel aan en wie weet gaat deze prijs met jou mee!',
                ]],
            ],
            [
                'type' => BlockType::Columns,
                'items' => [
                    [
                        'title' => 'Make-A-Wish Nederland',
                        'body' => 'Make-A-Wish Nederland vervult de liefste wensen van kinderen tussen 3 en 18 jaar met ernstige ziektes. Wij halen er geld voor op.',
                        'link_label' => 'Lees meer en doneer',
                        'link_url' => '/make-a-wish',
                        ...self::photo('make-a-wish.png', 'Make-A-Wish Nederland'),
                    ],
                    [
                        'title' => 'Praat mee op Discord',
                        'body' => 'Zoek teamgenoten en stel je vragen aan de organisatie.',
                        'link_label' => 'Open onze Discord',
                        'link_url' => 'https://discord.gg/3zhYPS3gZM',
                    ],
                ],
            ],
            [
                'type' => BlockType::Sponsors,
                'title' => 'Mede mogelijk gemaakt door',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function about(): array
    {
        return [
            [
                'type' => BlockType::Hero,
                'title' => 'Over ons',
                'body' => 'Wat is de Nacht van Cuijk?',
                ...self::photo('table-1400.jpg', 'Samen aan een lange tafel met koffie en spellen'),
            ],
            [
                'type' => BlockType::TextImage,
                'title' => 'Over Ons',
                'body' => 'De Nacht van Cuijk, een evenement dat al sinds 2009 een begrip is in de regio. De Nacht van Cuijk is een evenement dat twee keer per jaar wordt georganiseerd door de studenten van het Koning Willem 1 College in Cuijk.',
            ],
            [
                'type' => BlockType::Steps,
                'title' => 'Een Terugblik',
                'items' => [
                    ['title' => '2009', 'body' => 'In 2009 vond de allereerste Nacht van Cuijk plaats. Initiatiefnemers organiseerden samen met docenten Joris Albers, Pascal Dauphin en Koos Zagwijn de eerste edities. Sindsdien is het evenement alleen maar gegroeid.'],
                    ['title' => '2015', 'body' => 'In 2015 kreeg de Nacht van Cuijk erkenning van lokale televisiezenders, toen Rick Heijen de lokale media uitnodigde. Land van Cuijk bracht verslag uit van ons evenement. Dit markeerde het begin van onze groeiende bekendheid.'],
                    ['title' => '2018', 'body' => "In 2018 brak de Nacht van Cuijk door met een evenement dat meer dan 100 gamers trok, dankzij de inzet van Jordy Cornelissen. Het was een keerpunt voor ons, en we waren vastbesloten om de lat steeds hoger te leggen.\n\nIn datzelfde jaar werden de eerste competitieprijzen geïntroduceerd, mogelijk gemaakt door de inspanningen van Dirk Nuijs. Deze prijzen voegden een extra stukje beleving toe aan onze evenementen en zorgden voor een leukere nacht onder onze deelnemers."],
                    ['title' => '2023', 'body' => 'Ook het mediateam is verbeterd door een vernieuwde website te introduceren in 2023 door Justin Lama Perez. Op naar meer edities.'],
                ],
            ],
            [
                'type' => BlockType::Photos,
                'items' => [
                    self::photo('focus-1400.jpg', 'Een rij gamers in rode shirts achter hun pc'),
                    self::photo('night-2000.jpg', 'Gamers met koptelefoons achter hun computers in een lokaal'),
                ],
            ],
            [
                'type' => BlockType::TextImage,
                'title' => 'Onze Missie',
                'body' => "De Nacht van Cuijk is een levendig evenement met als missie studenten en gamers van verschillende niveaus samen te brengen. Of je nu een doorgewinterde professional bent of gewoon op zoek bent naar plezier, bij ons is iedereen welkom. Ons doel is een inclusieve sfeer te creëren waar ervaring geen barrière vormt en gamers elkaar kunnen ontmoeten.\n\nOnze LAN Party-evenementen spelen een centrale rol in deze missie. Ze bieden een unieke gelegenheid voor studenten en toekomstige studenten om niet alleen hun vaardigheden te tonen, maar ook nieuwe vriendschappen te sluiten. Het draait niet alleen om competitie, maar ook om het delen van passies en het opbouwen van een hechte gemeenschap.\n\nKom naar de Nacht van Cuijk en ervaar een plek waar gamingpassie samengaat met gezelligheid, inclusiviteit en plezier. We kijken ernaar uit om samen met jou onvergetelijke momenten te creëren tijdens onze LAN Party-evenementen!",
                ...self::photo('welcome-1400.jpg', 'Twee gamers met controllers, vrienden kijken mee'),
            ],
            [
                'type' => BlockType::Timeline,
                'title' => 'Tijdlijn',
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function contact(): array
    {
        return [
            [
                'type' => BlockType::ContactForm,
                'title' => 'Contact',
                'body' => 'Heb je een vraag over de Nacht van Cuijk? Stuur ons een bericht.',
                'button_label' => 'Versturen',
            ],
            [
                'type' => BlockType::Columns,
                'items' => [
                    [
                        'title' => 'Discord',
                        'body' => 'Zoek teamgenoten en stel je vragen aan de organisatie.',
                        'link_label' => 'Open onze Discord',
                        'link_url' => 'https://discord.gg/3zhYPS3gZM',
                    ],
                    [
                        'title' => 'Volg ons',
                        'body' => 'Je vindt ons op [Instagram](https://www.instagram.com/nachtvancuijk/) en [Facebook](https://www.facebook.com/NachtvanCuijk/).',
                    ],
                    [
                        'title' => 'Locatie',
                        'body' => "{locatie}\n\n{adres}",
                    ],
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function charity(): array
    {
        return [
            [
                'type' => BlockType::TextImage,
                'title' => 'Make-A-Wish',
                'body' => "Tijdens de Nacht van Cuijk op {datum} halen wij geld op voor Make-A-Wish Nederland.\n\nMake-A-Wish Nederland is een vrijwilligersorganisatie die de liefste wensen van kinderen tussen 3 en 18 jaar, met ernstige of soms levensbedreigende ziektes, wil vervullen.\n\nIn 2016 hebben wij al iemand laten langskomen op de Nacht van Cuijk, en mede door het opgehaalde geld tijdens die nacht hebben wij de wens laten uitkomen van Carijn (4 jaar), die leed aan leukemie. Carijns liefste wens was om een elfje te zijn, met als hoogtepunt echt te vliegen als een elf in een circus.\n\nOm geld op te halen voor Make-A-Wish Nederland willen wij jullie vragen om zoveel mogelijk lege statiegeldflessen of blikjes mee te nemen naar de Nacht van Cuijk. Inzamelpunten zullen staan in de aula en in lokaal 1.19C. De gehele opbrengst zal worden gedoneerd.\n\nWij, als organisatie, hopen een wens in vervulling te laten gaan.\n\nOrganisatie Nacht van Cuijk",
                'button_label' => 'Doneer hier',
                'button_url' => 'https://betaalverzoek.rabobank.nl/betaalverzoek/?id=BlMByC_nSmuAv0-vN8_oJg',
                ...self::photo('make-a-wish.png', 'Make-A-Wish Nederland'),
            ],
        ];
    }
}
