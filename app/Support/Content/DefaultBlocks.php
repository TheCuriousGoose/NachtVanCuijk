<?php

namespace App\Support\Content;

use App\Enums\BlockIcon;
use App\Enums\BlockPage;
use App\Enums\BlockType;
use App\Enums\ImageFocus;
use App\Models\EventBlock;
use App\Models\EventBlockItem;
use Illuminate\Database\Eloquent\Collection;

/**
 * The standard content of the pages. New editions can start from it, and without any edition the
 * site shows it. Dates, times, price, address and links are placeholders (see EditionText).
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
            BlockPage::Signup => self::signup(),
            BlockPage::Confirmation => self::confirmation(),
            BlockPage::Competitions => self::competitions(),
            BlockPage::Terms => self::terms(),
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
                'button_url' => route('signup.create', absolute: false),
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
                'button_url' => route('about', absolute: false),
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
                'button_url' => route('signup.create', absolute: false),
            ],
            [
                'type' => BlockType::CallToAction,
                'title' => 'Word jij 1 van de nachtbrakers?',
                'body' => 'De eerste paar aanmeldingen stromen al binnen! Meld je snel aan!',
                'button_label' => 'Inschrijven',
                'button_url' => route('signup.create', absolute: false),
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
                        'link_url' => '{discord}',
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
                        'link_url' => '{discord}',
                    ],
                    [
                        'title' => 'Volg ons',
                        'body' => 'Je vindt ons op [Instagram]({instagram}) en [Facebook]({facebook}).',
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
    private static function signup(): array
    {
        return [[
            'type' => BlockType::SignupForm,
            'title' => 'Inschrijven',
            'button_label' => 'Inschrijven',
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function confirmation(): array
    {
        return [[
            'type' => BlockType::ConfirmationSummary,
            'title' => 'Bedankt voor het inschrijven!',
            'body' => 'De bevestigingsmail kan in je spam terechtkomen.',
            'button_label' => 'Terug naar home',
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function competitions(): array
    {
        return [[
            'type' => BlockType::CompetitionForm,
            'title' => 'Competities',
            'body' => 'Dit zijn de competities die we deze editie van Nacht van Cuijk houden. Selecteer hieronder welke competities jij aan mee wilt doen',
            'button_label' => 'Inschrijven',
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function terms(): array
    {
        return [[
            'type' => BlockType::LongText,
            'title' => 'Algemene voorwaarden',
            // A backslash at the end of a line starts a new line without a new paragraph.
            'body' => <<<'TEXT'
## 1. Tickets

1.1. Door het aanmelden voor de Nacht van Cuijk gaat deelnemer akkoord met de algemene voorwaarden van de organisatie.\
1.2. Doorverkoop of doorgeven van tickets is niet toegestaan. Voor aanvang van het evenement ontvangt u uw ticket. Incheckcodes kunnen maar eenmalig worden gebruikt/geactiveerd.\
1.3. Men dient het toegangsbandje, als toegangsbewijs, zichtbaar voor organisatieleden te dragen. De organisatie en haar vrijwilligers zijn bevoegd om een bezoeker naar dit bewijs te vragen. Wanneer geconstateerd wordt dat een bezoeker onrechtmatig op de locatie verblijft, wordt de persoon verzocht om het terrein per direct te verlaten.\
1.4. Iedere deelnemer moet zich kunnen identificeren met een geldig studentenpas en dient dit op eerste verzoek van de organisatie te tonen.\
1.5. Wanneer een bezoeker de toegang tot de locatie – om welke reden dan ook – ontzegd of geweigerd wordt, zal hij in geen geval een betaald bedrag terugkrijgen.

## 2. Aansprakelijkheid

2.1. Deelname geschiedt op eigen risico. De organisator is niet aansprakelijk voor enige schade, hoe ook genaamd, die de deelnemer mocht lijden als gevolg van deelname. De organisatie is niet aansprakelijk voor verlies, diefstal, inbreuken op intellectuele eigendomsrechten van derden of vernieling van persoonlijke eigendommen. De deelnemer is te allen tijde aansprakelijk voor alle schade die door de deelnemer wordt toegebracht aan onder meer de organisatie, haar netwerk, het stroomnet, de locatie, stoelen, tafels, het sanitair, activiteiten, de infrastructuur, het parkeerterrein, overige deelnemers en andere externe partijen. Hierbij nadrukkelijk inbegrepen schade bij het aansluiten van materialen op ons netwerk en/of stroomnet.\
2.2. Deelnemer vrijwaart de organisatie voor alle aanspraken van derden die verband houden met de wijze waarop de deelnemer gebruik maakt van het netwerk tijdens het evenement. Bij het met opzet vernielen van eigendommen van anderen volgt tevens verwijdering van het terrein, zonder teruggave van een eventueel betaald bedrag. En is het voor de organisatie mogelijk om aangifte te doen bij de politie. De verwachting van de organisator is dat de deelnemer zich naar behoren zal gedragen. Instructies van medewerkers van het evenement dienen te worden opgevolgd.\
2.3. De deelnemer vrijwaart de organisator voor schade die derden mochten lijden als gevolg van een aan de deelnemer toe te rekenen handelen of nalaten met betrekking tot het evenement. De deelnemer dient afdoende verzekerd te zijn tegen het risico van aansprakelijkheid voor bedoelde schade.

## 3. Illegale activiteiten

3.1. Het in bezit zijn en/of gebruiken van een wapen is niet toegestaan. Onder deze regel valt ook het gebruik van zogeheten spudguns, paintballwapens en airsoftwapens. Overtredingen worden bestraft met verwijdering van de persoon/personen in kwestie van het evenement, zonder teruggave van een eventueel betaald bedrag.\
3.2. Elke vorm van hacken is verboden. Hieronder valt o.a. het onrechtmatig toegang verschaffen tot andere apparatuur van andere bezoekers, organisatie, of van anderen. Er wordt hierop streng toezicht gehouden, onder meer door het registreren en analyseren van (verdacht) netwerkverkeer.\
3.3. Deelnemer is het verboden schadelijke illegale software en materialen mee te nemen naar het evenement. Deelnemer is te allen tijde verantwoordelijk voor alle door zijn/haar meegebrachte software en materialen. Bij een geconstateerde overtreding zullen de officiële instanties op de hoogte worden gesteld. Bij een geconstateerde overtreding wordt deelnemer uitgesloten van verdere deelname aan het evenement, zonder teruggave van een eventueel betaald bedrag.\
3.4. Cheaten ofwel oneerlijk deelnemen aan competities tijdens het evenement is verboden. De organisatie bepaalt te allen tijde wat onder cheaten of oneerlijk deelnemen wordt verstaan. Bij een geconstateerde overtreding wordt deelnemer uitgesloten van verdere deelname aan het evenement, zonder teruggave van een eventueel betaald bedrag.\
3.5. De organisatie behoudt zich het recht voor om vermeende schendingen van de algemene voorwaarden te onderzoeken. Hierbij kan informatie over de gebruiker(s) of de klagende partij worden ingewonnen en kan het materiaal op de server en het netwerk van de organisatie worden onderzocht. Deelnemer machtigt de organisatie hierbij om samen te werken met gerechtelijke autoriteiten in het onderzoeken van vermeende criminele schendingen, rechthebbenden in het onderzoeken van inbreuken op intellectuele eigendomsrechten en systeembeheerders van andere internetproviders of netwerk- en computerfaciliteiten om op de naleving van de algemene voorwaarden toe te zien. Bij een dergelijke samenwerking kan bijvoorbeeld de gebruikersnaam, het IP-adres of andere identificerende informatie over een deelnemer worden doorgegeven, een en ander met inachtneming van de wettelijke privacyregelgeving.

## 4. Alcohol/verdovende middelen

4.1. Op het evenement zijn alcoholhoudende dranken niet toegestaan. Mocht een bezoeker toch alcoholhoudende dranken bezitten en/of nuttigen, dan zal deze van het evenement verwijderd worden, zonder teruggave van eventueel betaald bedrag.\
4.2. Gebruik van hard- of softdrugs is niet toegestaan. Bezoekers dienen zich te houden aan de wettelijke regels die in Nederland hiervoor gelden. Eenieder die wordt betrapt op het verkopen van hard- of softdrugs zal van de locatie worden verwijderd, zonder teruggave van een eventueel betaald bedrag en worden overgedragen aan de plaatselijke autoriteiten.\
4.3. Naast bovenstaande middelen is het toegestaan om energydrank, met mate, mee te nemen naar de Nacht van Cuijk. Om medische gebreken voor te zijn gebruiken wij hiervoor een richtlijn van 1.5 liter. Dit staat gelijk aan 3 blikken monster energy.\
4.4. Indien de deelnemer toch meer engeriedranken bij zich heeft kan hij deze afgeven bij de organisatie en aan het einde van het evenement weer afhalen.

## 5. Gedrag

5.1. Het is niet toegestaan om drank, etenswaren of andere artikelen te verkopen zonder toestemming van de organisatie. Het aanbrengen van reclame-uitingen en het uitdelen van goederen en goodies is niet toegestaan zonder vooraf schriftelijk overleg met de organisatie. Uitzondering hierop is logo’s op kleding. Overtreding van deze regels leiden tot een officiële waarschuwing en bij het negeren daarvan verwijdering van het terrein, zonder teruggave van een eventueel betaald bedrag.\
5.2. Het is verboden zich op de evenementen te gedragen op een wijze welke door anderen als provocerend, bedreigend, beledigend of discriminerend kan worden ervaren, dan wel als hinderlijk of als enigerlei wijze de orde en rust verstorend. Hieronder valt het scanderen van leuzen die door anderen als discriminerend kunnen worden ervaren. Een en ander ter beoordeling door gebruikers. Bij overtreding van deze regel zal door de organisatie of hiervoor aangewezen/bevoegde personen een waarschuwing geven. Bij herhaling van overtreding kan de toegang tot het evenement ontzegd worden, zonder teruggave van een eventueel betaald bedrag.\
5.3. In het geval van een vechtpartij tussen twee of meer personen zullen de betrokken personen tot de orde geroepen worden en gestopt worden. Als de betrokkenen het terrein niet vrijwillig willen verlaten, zullen zij worden overgedragen aan de politie.\
5.4. Afval dient te worden gedeponeerd in de daarvoor bestemde bakken/containers. Deze staan verspreid door het pand.\
5.5. Op het evenement is toegestaan om speakers mee te nemen, deze enkel op een acceptabel niveau geluid produceren. Bij overschrijding van een acceptabel niveau, bepaald door de organisatie, volgt een waarschuwing. Bij een tweede constatering volgt verwijdering van het evenement, zonder teruggave van een eventueel betaald bedrag.\
5.6. Het is voor bezoekers verboden om aan de apparatuur of bekabeling van de organisatie te komen. Zij kunnen altijd de hulp inroepen van de crew.

## 6. Media

6.1. De organisatie behoudt zich het recht voor om beeld- en/of geluidsopname, wel of niet in opdracht, te maken of laten maken. Personen die voorkomen in de opnamen kunnen geen recht doen gelden op enige vergoeding.\
6.2. De deelnemer verleent bij voorbaat toestemming aan de organisator voor openbaarmaking van gedurende of rond het evenement gemaakte foto’s en beeldmateriaal en dergelijke, waarop de deelnemer zichtbaar is.\
6.3. De organisatie is niet aansprakelijk voor beloften gemaakt door derden.

## 7. Prijzen

7.1. De organisatie behoudt zich het recht voor om prijzen aan te passen of te reduceren aan de hand van het aantal inschrijvingen.\
7.2. De prijswinnaar dient aanwezig te zijn bij de prijsceremonie. Indien dit niet het geval is, komt de gewonnen prijs te vervallen.
TEXT,
        ]];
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
