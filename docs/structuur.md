# Opbouw van de code

Waar wat staat. De code is Engels, alles wat een bezoeker of organisator leest is Nederlands, ook de urls van het panel en de website zijn Engels.

## Categorieen

Dezelfde namen komen terug in de controllers, de form requests, de views van het panel, de css van de pagina's, de tests en de volgorde van `routes/panel.php`.

| Categorie | Onderdelen |
| --- | --- |
| `Public` | paginas van blokken, inschrijven, competitie-inschrijving, contact, uitschrijven |
| `Panel/Signups` | aanmeldingen, bevestigingsmail, competities, aan de deur |
| `Panel/Messages` | berichten van de contactpagina |
| `Panel/Events` | edities, klaslokalen, games, de editiekiezer |
| `Panel/Content` | paginas, blokken, visuele editor, menu en footer, sponsors, tijdlijn |
| `Panel/Mail` | mailings, versturen, uitschrijvingen, testmail |
| `Panel/System` | dashboard, inloggen, instellingen, gebruikers |

## Wie doet wat

- **Controllers** (`app/Http/Controllers`) vertalen een verzoek naar een antwoord. Query's met regels erin en alles wat iets wijzigt volgens regels staat in een service of op het model. `LegacyRedirectController` stuurt oude adressen door.
- **Form requests** (`app/Http/Requests`) controleren de invoer.
- **Services** (`app/Services/{onderwerp}`) doen het werk:

| Service | Doet |
| --- | --- |
| `Content/PageRenderer` | een publieke pagina opbouwen uit blokken |
| `Content/PageService` | de ene lijst van pagina's (vast en eigen): zoeken, maken, aanpassen, verbergen, prullenbak |
| `Content/PageListQuery`, `Content/PageLinkRewriter` | de regels van de lijst in het panel, en links die meegaan met een nieuw adres |
| `Content/BlockService` | de standaardblokken, de kopie voor een nieuwe editie en het opruimen van fotos |
| `Content/PageDraftService`, `Content/DraftBlockValidator` | het concept van de visuele editor en de controle ervan |
| `Content/EditorConfigBuilder` | wat de editor in de browser over een pagina moet weten |
| `Cache/PublicContentCache` | de inhoud van de publieke paginas onthouden, zie hieronder |
| `Events/CurrentEventService` | welke editie geldt, zie hieronder |
| `Events/EventService` | een editie aanmaken, wijzigen en verwijderen |
| `Images/ImageUploadService` | fotos opslaan, verkleinen en verwijderen |
| `Mail/MailingAudienceQuery` | wie een mailing krijgt |
| `Mail/MailingSender` | de enige plek waar de status van een mailing verandert |
| `Mail/SchedulerHeartbeat` | of de planner draait |
| `Mail/MailSettings` | hoe mail verstuurd wordt |
| `Signups/SignupService` | inschrijvingen opslaan en verwijderen, met de vergrendelingen voor volle lokalen en dubbele adressen |
| `Signups/CheckInService` | aan de deur: binnen en betaald afvinken, ook met twee tegelijk |
| `Signups/CompetitionService` | wie bij welke game meedoet |
| `Signups/SignupListQuery`, `Signups/SignupCsvExporter` | de lijst om af te drukken en het CSV-bestand |
| `Signups/SignupStatistics` | de cijfers van het dashboard |
| `Settings/SiteSettings`, `Settings/SiteMenu` | instellingen, menu en footer |
| `System/DashboardWarnings` | de aandachtspunten op het dashboard |

- **Support** (`app/Support`) is kleine hulpcode zonder eigen toestand: `Content`, `Events` (agendabestand en routelink), `Images`, `Settings`, `Signups` (de bevestiging na het inschrijven) en `Legacy` (de import uit de oude database).
- **Enums**: `StandardPage` zijn de vaste pagina's; eigen pagina's zijn `App\Models\Page`. Beide zijn een `App\Support\Content\SitePage`, en blokken en concepten noemen een pagina bij haar `key()`.

## De editie

`CurrentEventService` is de enige plek die bepaalt welke editie bedoeld is. Nergens anders wordt dat geraden.

- `active()` is de editie op de website. Zonder actieve editie is dat `null`.
- `forPanel()` is de editie waarin de organisator werkt: de keuze uit "Je werkt in editie" in het menu van het panel, anders de actieve, anders de nieuwste. De keuze staat in de sessie en geldt dus per persoon.
- De keuze verandert niets op de website. Alleen **Activeren** bij Edities doet dat.

## Cache

Alleen de publieke paginas (middleware `EnsurePublicContentIsCached`) lezen uit `PublicContentCache`; het panel, de editor en verstuurde formulieren lezen de database. Elke wijziging gooit alles in een keer weg, na de commit. Een model dat op de website staat gebruikt `FlushesPublicContent`. Wijzig je zo'n tabel met de query builder of via een pivot, roep dan zelf `flush()` aan: daar komen geen model events van.

## Views

- De instellingen (`$site`) en het menu (`$menu`) krijgen views van een view composer in `AppServiceProvider`; een view haalt zelf geen services op.
- De publieke paginas delen een view, `resources/views/pages/show.blade.php`. De route geeft aan welke pagina het is.
- Componenten en css-klassen staan in [components.md](components.md).

## Adressen

- Gebruik in code en views altijd `route()`, nooit een pad uit de losse pols.
- Verandert een publiek adres, voeg dan het oude toe aan de lijst onderaan `routes/web.php` en zet bewaarde links om met een migratie, zoals `2026_12_27_000600_rewrite_links_to_english_paths.php`.
