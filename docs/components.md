# Componenten

Naslag voor de gedeelde componenten, CSS-blocks, JavaScript-haakjes, pagina's en routes. Waar de code staat, lees je in [structuur.md](structuur.md).

## Vooraf

- De inhoud van Home, Over ons, Make-A-Wish en Contact bestaat uit blokken die de organisatie zelf beheert (zie `docs/paginas.md`); de opmaak daarvan staat hieronder.
- Publieke pagina's laden `resources/css/app.css` + `resources/js/app.js`, het panel `resources/css/panel.css` + `resources/js/panel.js`. Dat regelen de layouts.
- De navigatie en footer komen uit de database (panel, **Menu en footer**). Een link die nergens heen gaat, wordt overgeslagen. Het logo gebruikt `route('home')`.
- Het menu van het panel gebruikt `route()`; deze routes moeten bestaan, anders geeft elke pagina een fout:
  - panel: `panel.home`, `panel.signups.index`, `panel.competitions.index`, `panel.events.index`, `panel.classrooms.index`, `panel.games.index`, `panel.sponsors.index`, `panel.timeline.index`, `panel.settings.index`, `panel.pages.current`, `panel.menu.index`, `panel.messages.index`, `panel.mailings.index`, `panel.logout`
- Alle uitvoer gaat via `{{ }}`. Schrijf in een vaste prop-tekst geen HTML-entities (`€` en `&`, niet `&euro;` of `&amp;`), anders wordt er dubbel ge-escaped.

## BEM-afspraken

- `block`, `block__element`, `block--modifier`; Engels, kebab-case, hooguit één elementniveau (nooit `card__body__title`).
- Eén block per Blade-component met dezelfde naam (`<x-form.field>` is `.form-field`, `<x-panel.table>` is `.panel-table`).
- Stylen alleen via één class: geen id's, geen tag- of geneste tag-selectors (uitzondering: `base/` en `.prose`), geen `!important`.
- Een block stijlt nooit de binnenkant van een ander block. Plaatsing eromheen doe je met een element-class van de pagina (bijvoorbeeld `class="signup__field--full"` op `<x-form.field>`).
- Toestand is een modifier (`public-nav__menu--open`) of een aria-attribuut. JavaScript hangt aan `data-*`, nooit aan classes of id's.
- Bestanden: `resources/css/{base,components,pages}/`; `app.css` en `panel.css` doen alleen `@import`.
- Geen `px`: `rem` voor maten, `em` voor media queries en waarden die met de tekst meeschalen. Controle: `grep -rnE '[0-9]px' resources/css resources/views --include=*.css --include=*.blade.php` mag alleen `views/mail` opleveren.

## Design tokens (`base/tokens.css`, panel-afwijkingen in `base/panel.css`)

| Token | Basis (`tokens.css`) | Panel |
| --- | --- | --- |
| `--color-brand` / `-hover` / `-active` | `#b100fe` / `#9a00de` / `#8200bc` | idem |
| `--color-accent` (links, focus) | `#d79bff` | `#7a00b0` |
| `--color-bg` (pagina) | `#12102f` | `#f3f2f8` |
| `--color-surface-deep` (header, footer, afwisselende sectie) | `#18153b` | idem |
| `--color-surface` (kaarten) | `#221f4b` | `#ffffff` |
| `--color-surface-alt` | - | `#eae8f4` |
| `--color-line` | `#3b376b` | `#dbd8ea` |
| `--color-text` / `-muted` | `#f5f3ff` / `#bbb7de` | `#1b1a2e` / `#55536e` |
| `--color-field` / `-field-text` / `-field-line` | `#12102f` / `#f5f3ff` / `#807bae` | `#ffffff` / `#17152e` / `#78759a` |
| `--color-field-placeholder` / `-invalid` | `#a19dc6` / `#ff6b7d` | `#6b6887` / `#c0152f` |
| `--color-scheme` (formuliervelden) | `dark` | `light` |
| `--color-plate` / `-plate-text` / `-plate-outline` (logo's) | `#f1eff9` / `#17152e` / `rgb(0 0 0 / 0.7)` | idem |
| `--color-nav` / `-nav-hover` | - | `#18153b` / `#2a2660` |
| `--color-error` / `-success` / `-warning` | `#ff9d9d` / `#6ee7a0` / `#ffd27a` | `#a3112a` / `#0f6b3a` / `#7a4b00` |
| `--font-ui` | Montserrat (400, 600, 700, 800) | idem |
| `--font-size-small` | `0.875rem` | `0.8125rem` |
| `--font-size-body` | `1rem` | `0.875rem` |
| `--font-size-control` | `1rem` | `0.875rem`, `1rem` bij touch |
| `--font-size-h3` | `clamp(1.125rem, 1.08rem + 0.2vw, 1.25rem)` | idem |
| `--font-size-h2` | `clamp(1.5rem, 1.35rem + 0.65vw, 1.875rem)` | `1.25rem` |
| `--font-size-h1` | `clamp(2rem, 1.7rem + 1.3vw, 2.75rem)` | `1.5rem` |
| `--font-size-hero` | `clamp(2.25rem, 1.8rem + 2vw, 3.5rem)` | - |
| `--line-heading` / `--line-text` | `1.15` / `1.55` | idem |
| `--space-1` t/m `--space-8` | `0.25 0.5 0.75 1 1.25 1.5 2 3` rem | idem |
| `--space-section` | `clamp(2rem, 1.5rem + 2.5vw, 4rem)` | - |
| `--space-card` / `--gutter` | `clamp(1rem, 0.75rem + 1vw, 1.5rem)` / `clamp(1rem, 4vw, 2rem)` | idem |
| `--radius-control` / `-card` / `-round` | `0.5rem` / `0.75rem` / `999rem` | idem |
| `--border` / `--focus-width` | `0.0625rem` / `0.125rem` | idem |
| `--container` / `--container-form` / `--measure` | `70rem` / `40rem` / `68ch` | idem |
| `--control-height` | `2.75rem` | `2.25rem`, `2.75rem` bij touch |
| `--touch-height` / `--header-height` / `--logo-height` | `2.75rem` / `4rem` / `3rem` (incl. transparante rand) | idem |
| `--duration` | `150ms` | idem |

### Publieke site

`base/public.css` wordt alleen door `app.css` geladen en overschrijft de basiswaarden; het panel verandert niet.

| Token | Waarde | Gebruik |
| --- | --- | --- |
| `--color-page` | `#130b24` | ondergrond, met `--color-glow-purple` `#3a1a62` en `--color-glow-wine` `#3b1a3b` als zachte gloed |
| `--color-text` / `-text-soft` / `-text-muted` | `#fbf6ff` / `#dcd2ee` / `#b9aed3` | tekst, lopende tekst, bijschriften |
| `--color-cream` | `#fff1e4` | de versleten koppen |
| `--color-accent` | `#ffc49b` | links, tijden en datum |
| `--color-brand` / `-hover` / `-active` | `#a50cf0` / `#8f0ad2` / `#7a08b4` | knoppen (volledig rond) |
| `--color-surface` / `-line` / `-field-line` / `-focus` | `#1e1336` / `#3c2d5c` / `#8b7aab` / `#c77dff` | velden en focus |
| `--color-sponsors` / `--color-ink` | `#f6efff` / `#2a1b45` | het ene lichte vlak (sponsors) |
| `--color-bar` / `-bar-full` / `-bar-track` | `#c58bff` / `#6d6189` / wit 12% | plekkenbalk |
| `--font-ui` / `--font-display` | Figtree / Dela Gothic One | Dela alleen voor de titel van de openingsfoto en de oproep |
| `--radius-control` / `-card` / `-pill` | `0.875rem` / `2rem` / `999rem` | |
| `--container` / `--gutter` / `--space-section` | `76rem` / `clamp(1.25rem, 5vw, 4rem)` / `clamp(3.5rem, 1.5rem + 5.5vw, 6.5rem)` | |

Vormgeving: rust gaat voor. Geen kaders of banden rond inhoud; het patroon staat alleen zwak naast de openingsfoto en bij de footer; tekeningetjes alleen klein bij stappen. Beeldmateriaal voor de textuur staat in `public/images/textures/` en is altijd decoratie.

## Layouts

### `<x-layouts.public>`
Props: `title` (wordt "{title} - Nacht Van Cuijk"), `description` (meta/OG; de pagina's van de site geven hun eigen omschrijving mee), `overlay` (de header ligt over de openingsfoto), `event` (editie voor het adres in de footer; zonder deze prop de huidige), `preview` (voorbeeldbalk en `noindex`, voor het panel). Overige attributen komen op `<body>`. Stacks: `head`, `scripts`. Bevat de skip-link en `<main id="main">`: zet zelf geen `<main>` in de pagina.

```blade
<x-layouts.public title="Contact" description="Neem contact op.">
    ...
</x-layouts.public>
```

### `<x-layouts.panel>`
Prop: `title`. Met CSRF-meta, `<x-panel.nav>` en `<main>`. Stacks: `head`, `scripts`.

```blade
<x-layouts.panel title="Aanmeldingen">...</x-layouts.panel>
```

### `<x-layouts.panel-guest>`
Prop: `title`. Gecentreerd met panel-logo, zonder navigatie.

```blade
<x-layouts.panel-guest title="Login">...</x-layouts.panel-guest>
```

## Pagina's uit blokken

Eigen pagina's (`/{slug}`, de laatste route als fallback) en oude adressen daarvan gaan door `Public\CustomPageController`; `/sitemap.xml` en `/robots.txt` door `Public\SitemapController`, dus zonder bestanden in `public/`. De webserver moet die twee aan PHP doorgeven.

`App\Services\Content\PageRenderer` levert een pagina: alleen de zichtbare blokken, in volgorde, en alleen de gegevens die die blokken nodig hebben. De publieke controllers gebruiken de huidige editie; het panel toont een voorbeeld van elke editie:

```php
app(PageRenderer::class)->view(StandardPage::Home, $event, preview: true);
```

Zonder editie verschijnt de standaardinhoud (`App\Support\Content\DefaultBlockBuilder`). Een editie waarvan alle blokken weg zijn, geeft een lege pagina met alleen een onzichtbare kop.

Alle pagina's gebruiken de view `pages/show`, die alles doorgeeft aan `<x-public.block-list>`, dat per blok `<x-blocks.{type}>` rendert (props: `block`, `event`, `data`, `page`, `heading`, `reverse`). Alle teksten gaan door `App\Support\Content\EventPlaceholders`, zodat `{datum}`, `{tijd}` en dergelijke ingevuld worden. Een blok zonder inhoud of gegevens rendert niets. De eerste openingsfoto (of anders het eerste tekstblok of contactformulier) levert de `<h1>`; `data['preview']` is waar in het voorbeeld van het panel.

| Component | Toont | Verschijnt niet als |
| --- | --- | --- |
| `blocks.hero` | foto met titel, tekst en knop; op home met datum en aftelling | (altijd) |
| `blocks.facts` | rij korte weetjes | er geen items zijn |
| `blocks.text-image` | tekst met foto; meerdere wisselen van kant. Een heel brede afbeelding geldt als logo en staat boven de titel | er geen titel, tekst of beeld is |
| `blocks.steps` | genummerde stappen met eventueel een tekeningetje | er geen items zijn |
| `blocks.competitions` | de games van de editie | er geen games zijn |
| `blocks.photos` | een brede foto met daaronder paren; bij precies twee foto's alleen het paar | er geen bruikbare foto is |
| `blocks.places` | vrije plekken per lokaal, zonder namen | de inschrijving dicht is of alles vol is |
| `blocks.call-to-action` | grote oproep; vanaf 50 aanmeldingen de tekst van het item | de inschrijving dicht is |
| `blocks.columns` | onderwerpen naast elkaar; een heel breed beeld vervangt de kop | er geen items zijn |
| `blocks.sponsors` | alle sponsors op het lichte vlak | er geen sponsors zijn |
| `blocks.timeline` | de tijdlijn | er geen momenten zijn |
| `blocks.contact-form` | het contactformulier (alleen op Contact); zonder zichtbaar blok geeft `POST /contact` een 404 | (altijd) |
| `blocks.signup-form` | het inschrijfformulier, of de melding dat inschrijven niet kan; vast blok van Inschrijven | (altijd) |
| `blocks.confirmation-summary` | datum, naam en plek na het inschrijven; vast blok van Bevestiging | (altijd) |
| `blocks.competition-form` | de games om te kiezen; vast blok van Competities | (altijd) |
| `blocks.long-text` | lange tekst met tussenkoppen en lijstjes (`.prose`), zoals de voorwaarden | er geen titel of tekst is |

Een pagina waar `StandardPage::needsContent()` waar is (de drie formulierpagina's en de voorwaarden) toont zonder eigen blokken de standaardblokken, en een vast blok ontbreekt er nooit (`PageRenderer`). `BlockService::ensure()` legt ze vast zodra de editor de pagina opent. Voorbeeld en editor sturen niets: de formulieren hebben daar `method="dialog"` en geen adres, en de bevestiging toont voorbeeldgegevens. Markdown gaat door `EventPlaceholders::markdown()`: getypte HTML en onveilige links vallen weg en `#` wordt `##`.

Een nieuw bloktype: voeg het toe aan `BlockType`, maak `components/blocks/{waarde}.blade.php` en `css/components/public-{naam}.css` (in `app.css`), en haal de gegevens zo nodig op in `PageRenderer`. Geef het ook de attributen voor de editor (zie hieronder) en een voorbeeld in `tests/Feature/Panel/Content/BlockSamples.php`.

## Visuele editor

`routes/editor.php` (geladen door `routes/panel.php`, prefix `/panel/events/{event}/pages/{page}/editor`, namen `panel.editor.*`):

| Route | Doet |
| --- | --- |
| `GET /` (`show`) | het scherm `panel/content/editor/show` met `$config` |
| `GET /document` | de hele pagina voor het frame, uit het concept of anders wat online staat |
| `PUT /draft` | concept opslaan: `{revision, blocks}` |
| `POST /render` | HTML per blok voor niet opgeslagen blokken |
| `POST /photos` | foto uploaden voor het concept |
| `POST /publish`, `DELETE /draft` | concept op de website zetten of weggooien: `{revision}` |

Een concept is een rij in `event_page_drafts` (per editie en pagina). `App\Services\Content\PageDraftService` doet openen, opslaan, renderen, publiceren en weggooien; `App\Services\Content\DraftBlockValidator` controleert alles wat de browser stuurt. De regels per veld staan in `App\Support\Content\BlockRules`. Een concept mag onvolledig zijn, publiceren niet; onveilige waarden worden altijd geweigerd (422). Een verouderde `revision` of een intussen aangepaste pagina geeft 409 (`reason` is `draft` of `live`). Publiceren behoudt de ids van blokken en onderdelen. De rij blijft na publiceren en weggooien bestaan, zodat `revision` alleen oploopt.

Een vast blok (`BlockType::isFixed()`) kan niet weg, niet verborgen, niet dubbel en niet naar een andere pagina. Vast zijn `signup-form`, `confirmation-summary` en `competition-form`.

De blokcomponenten krijgen in de editor `$data['editor']`, een `App\Support\Content\EditorMarkupRenderer`. Daarbuiten geeft die precies de gewone HTML; `PublicHtmlUnchangedTest` bewaakt dat. In de editor:

| Attribuut | Op |
| --- | --- |
| `data-editor-block` (en `data-editor-hidden`) | de buitenste `<section>` of `<div>` van een blok |
| `data-editor-field`, `data-editor-format` (`plain` of `rich`), `data-editor-hint` | een tekst die je op de pagina typt, ook als zij leeg is |
| `data-editor-image` | een foto die je kunt vervangen |
| `data-editor-item` | een onderdeel |
| `data-editor-token` | een woord tussen accolades, met de ingevulde waarde erin |
| `data-editor-blank`, `data-editor-note` | een blok zonder iets om te tonen, en de uitleg daarbij |

Componenten hiervoor staan in `components/editor/` (`block`, `document`, `rich`, `copy`, `label`, `action`, `image`, `empty`).

## Publieke componenten

### `<x-public.nav>` en `<x-public.footer>`
Zitten al in de layout. De links komen uit `App\Services\Settings\SiteMenu` (zie [Menu, footer en instellingen](#menu-footer-en-instellingen)). Een link naar Home toont alleen in het mobiele menu (`--mobile-only`). De paarse knop staat buiten het menu en is ook op een telefoon altijd zichtbaar. De actieve pagina krijgt `aria-current="page"`. Prop van de nav: `overlay` (met een donker verloop, zodat de links ook op een lichte foto leesbaar zijn). Prop van de footer: `event` (naam en adres van de locatie; zonder editie uit de instellingen).

```blade
<x-public.nav />
<x-public.footer :event="$event" />
```

### `<x-public.image>`
Een `App\Support\Images\PageImage` (van `$block->image()` of `$item->image()`) als `<img>` met `srcset`, afmetingen, alt en het gekozen focuspunt (`--focus`, gebruik `object-position: var(--focus, 50% 50%)`). Props: `image`, `sizes`; standaard `loading="lazy"`. Rendert niets zonder beeld.

```blade
<x-public.image :image="$block->image()" class="public-text-image__image" sizes="(min-width: 52em) 60vw, 100vw" />
```

### `<x-public.rich-text>`
Tekst uit het panel: Markdown zonder ruwe HTML of onveilige links, met de plaatshouders ingevuld. Props: `text`, `event`. Rendert niets zonder tekst.

```blade
<x-public.rich-text :text="$block->body" :event="$event" />
```

### `<x-public.action>`
Knop of link uit het panel. Props: `label`, `url`, `event`, `button` (dwingt een knop af). Alleen eigen paden, `http(s)` en `mailto`; inschrijven en externe sites (behalve Discord) worden een knop, andere een tekstlink. Externe links openen in een nieuw tabblad.

```blade
<x-public.action :label="$block->button_label" :url="$block->button_url" :event="$event" />
```

### `<x-public.classroom-choice>`
Een lokaal als radiokeuze op één regel: nummer, balk en "9 vrij" of "vol" (dan uitgeschakeld). Props: `id`, `number`, `capacity`, `taken`, `checked`, `invalid`, `name` (standaard `classroom_id`).

```blade
<x-public.classroom-choice :id="$classroom->id" :number="$classroom->number" :capacity="$classroom->capacity" :taken="$classroom->signups_count" />
```

### `<x-public.sponsor-card>`
Props: `name`, `logo` (pad onder `public/`), `url` (optioneel; `javascript:`-achtige waarden vervallen).

```blade
<x-public.sponsor-card :name="$sponsor->name" :logo="$sponsor->logo_path" :url="$sponsor->website_url" />
```

### `<x-public.game-card>`
Props: `title`, `image`, `id`, `checked`, `href`. Met `href` is de kaart een link (home); anders een checkbox `games[]` met id `game-{id}`, waarbij `old('games')` wint van `checked`. De fout voor `games` zet de pagina zelf.

```blade
<x-public.game-card :id="$game->id" :title="$game->title" :image="$game->image_path" />
<x-public.game-card :href="route('competitions.create')" :title="$game->title" :image="$game->image_path" />
```

### `<x-public.timeline>`
Prop: `items` (modellen met `title`, `happened_on`, `description`, `image_path`), oudste eerst. Rendert niets zonder items; de kop komt van het blok `blocks.timeline`.

```blade
<x-public.timeline :items="$timelineItems" />
```

## Algemene componenten

### `<x-button>`
Props: `type` (standaard `submit`), `href` (rendert dan een `<a>`), `variant`: `secondary`, `quiet` (zonder rand), `danger` (verwijderen), `large`, `small`, `block`; combineren met een spatie. Met `target="_blank"` komt `rel` er vanzelf bij.

```blade
<x-button variant="large block">Inschrijven</x-button>
<x-button :href="route('home')" variant="secondary">Terug naar home</x-button>
```

### `<x-alert>`
Props: `type` (`info`, `success`, `warning`, `error`), `message`. Rendert niets zonder tekst.

```blade
<x-alert type="success" :message="session('success')" />
```

### `<x-recaptcha>`
Prop: `name` (foutsleutel, standaard `g-recaptcha-response`). Widget en script alleen als `services.recaptcha.site_key` gevuld is; de fout wordt altijd getoond.

```blade
<x-recaptcha />
```

## Formulieren

### `<x-form.field>`
Props: `name`, `label`, `required`, `hint`, `for` (ander id), `variant` (`small`, voor filterbalken). Toont label, hint, slot en `@error`; een eigen foutmelding kan via `<x-slot:error>`. Overige attributen (class, `hidden`, `data-*`) komen op de wrapper. `name`, `required`, `hint` en `for` worden doorgegeven aan de `x-form.*` control erin.

```blade
<x-form.field name="student_number" label="Leerlingnummer" hint="..." required>
    <x-form.input />
</x-form.field>
```

### `<x-form.input>`
Props: `name`, `type` (`text`; ook `email`, `url`, `number`, `date`, `datetime-local`, `password`, `search`), `value` (een Carbon/DateTime wordt vanzelf goed opgemaakt voor `date` en `datetime-local`), `required`, `for`, `variant` (`small`). Voor tekst over meer regels is er `<x-form.textarea>` (props: `name`, `value`, `required`, `rows`), die zich verder hetzelfde gedraagt. Houdt `old()` vast (niet bij password/file), zet `aria-invalid` en `aria-describedby`. Alle overige attributen komen op de `<input>`.

```blade
<x-form.input type="email" autocomplete="email" placeholder="Je Email hier..." />
```

### `<x-form.select>`
Props: `name`, `options` (`[waarde => tekst]`), `selected` (bool en int mogen), `placeholder` (`Maak een keuze`; `false` laat hem weg), `required`, `for`. De slot voegt extra `<option>`s toe.

```blade
<x-form.select :options="['1' => 'Ja', '0' => 'Nee']" />
```

### `<x-form.checkbox>`
Props: `name` (mag `games[]`), `value` (`1`), `label`, `checked`. Na een mislukte verzending wint de oude invoer, ook als alles uitgevinkt was.

```blade
<x-form.checkbox name="games[]" :value="$game->id" :label="$game->title" :checked="in_array($game->id, $selectedGames, true)" />
```

### `<x-form.image>`
Bestandsveld met voorbeeld van de huidige afbeelding. Zet het in een `<x-form.field>` en geef het formulier `enctype="multipart/form-data"`. Props: `name`, `current` (pad onder `public/`), `alt`, `required` (telt alleen zonder huidige afbeelding), `for`, `accept` (`image/jpeg,image/png,image/webp`), `types` (tekst over type en grootte, standaard "JPG, PNG of WebP, maximaal 2 MB en 4000 x 4000 pixels.").

```blade
<x-form.field name="logo" label="Logo">
    <x-form.image :current="$sponsor->logo_path" alt="Huidig logo" />
</x-form.field>
```

## Panel

### `<x-panel.nav>`
Geen props; zit al in de layout. Zijbalk vanaf 64em, daaronder een bovenbalk met menuknop. De items staan in vier groepen (Home, Deelnemers, Organisatie, Beheer) en blijven actief op subpagina's (`panel.events.*` enzovoort; Instellingen ook op `panel.users.*`). Uitloggen is een POST-formulier. Boven het menu staat de editiekiezer (zie [structuur.md](structuur.md)).

```blade
<x-panel.nav />
```

### `<x-panel.page-header>`
Prop: `title` (de `<h1>`). De slot is de actieregel rechts.

```blade
<x-panel.page-header title="Aanmeldingen" />
```

### `<x-panel.table>`
Props: `headers` (strings of `['label' => ..., 'class' => ...]`), `paginator` (toont aantal resultaten en paginering met behoud van filters), `empty`, `stack` (op smalle schermen wordt elke rij een kaart; `stack="wide"` doet dat tot en met 64em), `noun` (woord bij het aantal), `label` (naam van het scrollgebied, dat alleen opzij schuift). Zonder rijen in de slot verschijnt `empty`.

Rijen schrijf je zelf met `panel-table__row` en `panel-table__cell` (`--center` om te centreren); bij `stack` krijgt elke cel `data-label`. Een gestapelde tabel heeft onder 48em geen eigen scrollvak: de pagina scrolt. De inschrijvingenlijst maakt daar van elke rij een compacte kaart met eigen elementclasses (`signup-list__row`, `signup-list__cell--*`, in `css/pages/signups/signup-list.css`). Kopklasse: `panel-table__heading--center`.

```blade
<x-panel.table stack label="Inschrijvingen" :headers="['Voornaam']" :paginator="$signups">
    @foreach ($signups as $signup)
        <tr class="panel-table__row">
            <td class="panel-table__cell" data-label="Voornaam">{{ $signup->first_name }}</td>
        </tr>
    @endforeach
</x-panel.table>
```

### `<x-panel.filter-select>`
Props: `name`, `label`, `options`, `all` (`Alles`, waarde leeg; `false` laat hem weg), `selected`. De query-waarde wint van `selected`; een actief filter wordt gemarkeerd (niet bij `:all="false"`, zoals de editiekeuze). Id is `{name}-filter`.

```blade
<x-panel.filter-select name="present" label="Aanwezigheid:" :options="['1' => 'Aanwezig', '0' => 'Afwezig']" />
```

### `<x-panel.toggle>`
Props: `url`, `field`, `label` (aria-label), `checked`. `panel.js` stuurt `PATCH {field: true|false}` als JSON met CSRF-token. Antwoord moet 2xx zijn (geen redirect), anders springt de schakelaar terug met een melding.

```blade
<x-panel.toggle :url="route('panel.signups.update', $signup)" field="is_present" :label="'Aanwezig: '.$signup->full_name" :checked="$signup->is_present" />
```

### `<x-panel.confirm>`
Bevestiging zonder JavaScript: een knop opent een `<dialog popover>` met "Annuleren" en het echte formulier (met CSRF). Escape sluit. Props: `id` (uniek per pagina), `action`, `method` (`POST`, `PUT`, `DELETE`), `title`, `label` (tekst van de knop), `confirm` (tekst in het venster, standaard `label`), `danger`, `trigger` (variant van de knop die het venster opent, standaard `quiet small`; onder een bewerkformulier `danger small`). De slot is de uitleg.

```blade
<x-panel.confirm :id="'delete-'.$sponsor->id" :action="route('panel.sponsors.destroy', $sponsor->id)" method="DELETE" title="Sponsor verwijderen?" label="Verwijderen" danger>
    <p>{{ $sponsor->name }} wordt verwijderd.</p>
</x-panel.confirm>
```

### `<x-panel.badge>`
Prop: `tone` (`neutral`, `success`, `warning`). Altijd met tekst, kleur is niet de enige aanduiding.

```blade
<x-panel.badge tone="success">Ja</x-panel.badge>
```

### Paginering
`resources/views/vendor/pagination/panel.blade.php` (`.pagination`), alleen gestyled in het panel; `<x-panel.table>` gebruikt hem vanzelf.

## CSS-blocks zonder component

| Block | Gebruik |
| --- | --- |
| `public-section` (`--page` eerste sectie onder de header) | paginasectie; daarin `public-section__inner` (`--narrow`, `--form`), `__header`, `__title`, `__intro`, `__link` |
| `public-worn` | versleten roomwitte letters (alleen titel van de openingsfoto en oproep) |
| `public-rich-text` (`--lead` onder een sectiekop) | lopende tekst uit het panel, via `<x-public.rich-text>` |
| `visually-hidden` | alleen voor schermlezers |
| `prose` | lange tekst met gewone `h2` en `p` |
| `panel-form` | compact formulier in twee kolommen; `__full`, `__legend`, `__checks`, `__error`, `__actions` |
| `panel-actions` | knoppen in een tabelrij (`variant="quiet small"`) |
| `panel-thumb` | miniatuur in een tabel: `<span class="panel-thumb"><img class="panel-thumb__image" ...></span>` |
| `panel-toolbar` | keuzeveld boven een lijst, met `panel-toolbar__actions` |
| `panel-badges` | meerdere badges bij elkaar in een cel |
| `panel-note` | melding even breed als een formulier (`<x-alert class="panel-note">`) |
| `panel-remove` | verwijderknop onder een bewerkformulier, uitgelijnd met de formulierknoppen |
| `signup-list__more` | `<details>` met de extra filters; dicht op een telefoon (open als er een filter actief is), vanaf 48em altijd zichtbaar |

## Menu, footer en instellingen

- `App\Services\Settings\SiteSettings`: de instellingen uit de tabel `settings` (sleutel, waarde). Alleen wat afwijkt van de standaard wordt bewaard; wachtwoorden en sleutels blijven in `.env`.
- `App\Services\Settings\SiteMenu`: de tabellen `menu_items` en `menu_columns`. `App\Support\Settings\MenuLink` zet een opgeslagen link (`page:about`, `/pad`, `https://...`, `{discord}`) om in een adres, of in niets als de pagina niet bestaat.
- `App\Enums\StandardPage` is de ene lijst van pagina's, ook voor het menu en de linksuggesties bij blokken. Een nieuwe publieke pagina voeg je daar toe.
- Beide services zijn `scoped` (een keer lezen per verzoek). Wijzigen gaat via de service; `forget()` is de ene plek om te legen, ook voor een latere cache over verzoeken heen. In een test met meer verzoeken: `$this->app->forgetScopedInstances()`.
- `<x-panel.tabs>` (`tabs`: label => `[url, current]`) toont tabbladen; `<x-panel.settings-tabs>` zijn die van Instellingen. `<x-panel.menu-items>` en `<x-panel.menu-link-field>` horen bij Menu en footer. `<x-panel.other-event-notice>` (`event`, `route`) zegt dat een lijst niet over de editie gaat waarin je werkt.

## Mail

De HTML-mails (`views/components/mail/`: `layout`, `card`, `summary`, `text`) gebruiken dezelfde sfeer met tabellen, inline stijlen en `px` (dat is daar bewust). Zie `docs/mail.md` voor het versturen.

| Rol | Hex |
| --- | --- |
| Achtergrond / kopbalk | `#0c0718` / `#0a0613` |
| Lichte kaart met tekst / tekst erop | `#f3edff` / `#1c1338` |
| Overzicht van de aanmelding / lijn daarin / labels | `#2a1b52` / `#4a3a72` / `#d8d0ee` |
| Tekst onderaan / links en datum | `#f6f1ff` / `#ffb27d` |

## JavaScript-haakjes

| Attribuut | Werking |
| --- | --- |
| `data-nav-toggle`, `data-nav-menu`, `data-open-class` | menuknop (in de nav-componenten; `js/nav.js`), Escape sluit |
| `data-visitor-select` + `data-classroom-field` | (publiek en panel, `js/signup-classroom-field.js`) lokaalveld alleen bij waarde `0` (deelnemer). Het veld is zonder JavaScript gewoon zichtbaar: zet er **geen** `hidden` en geen `required` op (de server valideert en negeert het lokaal bij bezoekers). CSS (`@media (scripting: enabled)`) verbergt het al voor de eerste weergave, zolang beide velden in hetzelfde `<form>` staan. Werkt ook met `old()`. Het attribuut mag ook op een omhulsel staan: in het aanmeldformulier van het panel zitten het lokaal en "Toch plaatsen in vol lokaal" samen in zo'n `div` |
| `data-toggle-url`, `data-toggle-field`, `data-toggle-status` | in `<x-panel.toggle>` (`js/panel.js`) |

## Pagina's en routes

De views zelf zijn het voorbeeld; hieronder staat waar je ze vindt.

### Publiek (`routes/web.php`, view `resources/views/pages/show`, uitschrijven `pages/unsubscribe`)

| Pagina | Url | Routenaam |
| --- | --- | --- |
| Home (blokken) | `GET /` | `home` |
| Over ons (blokken, met tijdlijn) | `GET /about` | `about` |
| Inschrijven | `GET`, `POST /signup` | `signup.create`, `signup.store` |
| Bevestiging | `GET /signup/confirmation` | `signup.confirmation` |
| Competities | `GET`, `POST /competitions` | `competitions.create`, `competitions.store` |
| Make-A-Wish (blokken) | `GET /make-a-wish` | `make-a-wish` |
| Contact (blokken, met formulier) | `GET`, `POST /contact` | `contact`, `contact.store` |
| Algemene voorwaarden | `GET /terms` | `terms` |

### Panel (`routes/panel.php`, prefix `/panel`, namen beginnen met `panel.`)

Alles behalve inloggen vraagt een ingelogde gebruiker (`auth`, `auth.session`).

| Onderdeel | Routes (naam zonder `panel.`) | Views in `resources/views/panel/` |
| --- | --- | --- |
| Inloggen en uitloggen | `login` (GET en POST), `logout` (POST) | `system/login` |
| Dashboard | `home` | `system/dashboard` |
| Editiekiezer | `event-selection.update` (POST) | in het menu |
| Berichten (`/messages/{contactMessage}`) | `messages.index`, `.show`, `.unread` (POST), `.destroy` | `contact-messages/index`, `contact-messages/show` |
| Aanmeldingen | `signups.index`, `.create`, `.store`, `.edit`, `.save` (PUT), `.update` (PATCH, alleen de schakelaars), `.destroy` | `signups/index`, `signups/form` |
| Competitie | `competitions.index` | `signups/competition-entries` |
| Edities (`/events/{event}`) | `events.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy`, `.activate`, `.open`, `.close` (laatste drie POST) | `events/index`, `events/form` |
| Klaslokalen (`/classrooms/{classroom}`) | `classrooms.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy` | `events/classrooms/index`, `events/classrooms/form` |
| Games | `games.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy` | `events/competition-games/index`, `events/competition-games/form` |
| Pagina's (`/pages`, `/events/{event}/pages`) | `pages.current`, `.index`, `.preview`; bewerken gaat in de visuele editor | `content/pages/index` |
| Sponsors | `sponsors.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy` | `content/sponsors/index`, `content/sponsors/form` |
| Tijdlijn (`{timelineItem}`) | `timeline.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy` | `content/timeline/index`, `content/timeline/form` |
| Visuele editor | `editor.show`, `.document`, `.draft` (PUT), `.discard` (DELETE), `.render`, `.photos`, `.publish`, zie [Visuele editor](#visuele-editor) | `content/editor/show` |
| Menu en footer (`/menu`) | `menu.index`, `.create`, `.store`, `.edit`, `.update`, `.destroy`, `.move`, `.visibility`, `.button`, `.copyright`, `.columns.store`, `.columns.update`, `.columns.destroy` | `content/menu/index`, `content/menu/item-form` |
| Instellingen | `settings.general`, `settings.general.update` (PUT), `settings.index` | `system/settings/general`, `system/settings/index` |
| Gebruikers | `users.store`, `users.edit`, `users.password` (PUT), `users.destroy` | `system/settings/index`, `system/settings/password` |

Oude urls (`*.php` en de Nederlandse paden zoals `/inschrijven`) sturen met 301 door en houden de query string, zowel publiek als in het panel. `/f1-hotlaps` bestaat niet meer en stuurt naar `/`.

### Afspraken die afwijken van wat je zou verwachten

- Een aanmelding opslaan is `PUT` naar `panel.signups.save`; `panel.signups.update` (`PATCH`) is er alleen voor de schakelaars.
- De lijststaat (editie en filters) gaat als `return[...]` mee door toevoegen, bewerken en verwijderen (`$back`).
- Er is geen `users.update`: een wachtwoord wijzigen is `panel.users.password`. Toevoegen, wijzigen en verwijderen van gebruikers is begrensd (5 per minuut) en vraagt je eigen huidige wachtwoord.
- Een gebruiker verwijderen gebruikt daarom niet `<x-panel.confirm>`, maar dezelfde `panel-confirm`-markup met een wachtwoordveld in `system/settings/index`.
- Editie verwijderen verschijnt alleen zonder aanmeldingen; een klaslokaal alleen zonder aanmeldingen.
- De frietkarprijs toon je als `'€ '.number_format((float) $event->snack_car_price, 2, ',', '.')`.
- In panelformulieren staan hint en foutmelding onder het veld (`panel-form` zet `--field-hint-order`), zodat velden in een rij uitgelijnd blijven.

## Oude class/id naar nieuwe BEM-class

"-" betekent: element of class is vervallen.

### Alle publieke pagina's (header, nav, footer)

| Oud | Nieuw |
| --- | --- |
| `.wrapper` | public-layout, public-layout__main |
| `.nav-wrapper, #nav-wrapper` | public-nav, public-nav__inner |
| `.logo` | public-nav__logo, __logo-image |
| `.nav-pages, .mobile-nav` | public-nav__menu (één menu) |
| `ul.nav-list, .mobile-nav-items-wrapper` | public-nav__list |
| `.nav-items, .mobile-nav-item` | public-nav__item (--mobile-only) |
| `.nav-items > a, .mobile-nav-item > a` | public-nav__link |
| `.icon` | public-nav__toggle |
| `.bar` | public-nav__bar |
| `#nav-links` | #public-nav-menu (alleen aria) |
| `footer` | public-footer |
| `.copyright` | public-footer__copyright |
| `.socials` | public-footer__list |
| `.social-button` | public-footer__link (--social) |
| `.ag, .ag > a` | public-footer__link |

### Gedeeld

| Oud | Nieuw |
| --- | --- |
| `.button` | button (--secondary, --large, --small, --block) |
| `.error` | form-field__error, recaptcha__error |
| `label > span` | form-field__required |
| `form > div > p` | form-field__hint |
| `input[type=text\|email]` | form-input |
| `select` | form-select |
| `label` | form-field__label |
| `.grecaptcha, .grecaptcha-comp` | recaptcha |

### Home, Over ons en Make-A-Wish

De oude vaste opmaak is vervangen door blokken; zie "Pagina's uit blokken".

| Oud | Nieuw |
| --- | --- |
| `.frontpage, .background, .text` | public-hero (__image, __content, __title, __text) |
| `.section-kw1c` | public-text-image |
| `.section-almost100` | public-call-to-action |
| `.section-sponsors, .card` | public-sponsors, public-sponsor-card |
| `.terug-blik-item` | public-steps |
| `.mission-text-image-container` | public-text-image |
| `.mAw-header, .mAw-img, .donate_btn` | public-text-image (__logo) |

### Inschrijven

| Oud | Nieuw |
| --- | --- |
| `.signup-wrapper` | public-section, public-section__inner |
| `.signup` | public-section__title, signup__when |
| `.content-wrapper` | - |
| `.form` | signup__form |
| `.firstname, .lastname, .student-number, .email, .visitors, .snackcar` | form-field in signup__fields |
| `.classroom, #classroom-section` | form-field + data-classroom-field |
| `.acceptag` | signup__terms |
| `.submit` | button button--large button--block |
| `.sign-up-image` | - |
| `.image-center` | signup__discord (alleen een link) |

### Bevestiging

| Oud | Nieuw |
| --- | --- |
| `.thank-you-wrapper` | public-section |
| `.thank-you-card` | public-section__inner confirmation, confirmation__details |
| `hr` | - |

### Competities

| Oud | Nieuw |
| --- | --- |
| `.comp-wrapper` | public-section |
| `.comp-header` | public-section__header |
| `.comp-body` | public-section__inner |
| `.comp-card-wrapper` | competitions__games |
| `.comp-card` | public-game-card (__input, __label, __image, __title, __check) |
| `input[name=comp-email]` | form-input in competitions__field (naam: email) |
| `button[type=submit]` | button button--large |

### Contact en voorwaarden

| Oud | Nieuw |
| --- | --- |
| `.soon-wrapper` | public-section |
| `.wrapper-ag` | public-section |
| `.center` | public-section__inner--narrow prose |

### Panel

| Oud | Nieuw |
| --- | --- |
| `nav` | panel-nav |
| `.nav-hr` | panel-nav__divider |
| `.nav-items > a` | panel-nav__link |
| `.credit` | panel-nav__credit |
| `.wrapper` | panel-layout__content |
| `.wrapper-header` | panel-page-header |
| `.wrapper > hr` | - |
| `.login-wrapper` | panel-guest-layout |
| `.login` | panel-guest-layout__box, login__form |
| `.login-image` | panel-guest-layout__logo |
| `.signups` | panel-layout__content |
| `.filters, .filters > form` | signup-list__filters |
| `.filters > form > div` | panel-filter-select |
| `.signups-table` | panel-table__table |
| `.signups > form` | panel-table |
| `.extra-width` | panel-table__heading--wide |
| `input[type=checkbox] in tabel` | panel-toggle__input |
