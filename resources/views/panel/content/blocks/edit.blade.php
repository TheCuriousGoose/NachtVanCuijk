@php
    use App\Enums\BlockType;
    use App\Models\EventBlockItem;
    use App\Support\Content\EditionText;

    $type = $block->type;
    $fields = $type->fields();
    $title = $type->label().' bewerken';
    $items = $block->items;
    $itemLegend = match ($type) {
        BlockType::Facts => 'Weetjes',
        BlockType::Steps => 'Stappen',
        BlockType::Photos => "Foto's",
        BlockType::Columns => 'Kolommen',
        BlockType::CallToAction => 'Andere tekst vanaf 50 aanmeldingen',
        default => null,
    };
    // Where the content of a data block comes from.
    $sources = match ($type) {
        BlockType::Competitions => ['De games komen uit deze editie.', [['Games aanvinken bij de editie', route('panel.events.edit', $event)], ['Games beheren', route('panel.games.index')]]],
        BlockType::Places => ['De vrije plekken worden geteld uit de klaslokalen en aanmeldingen. Alleen zichtbaar als de inschrijving open is.', [['Klaslokalen beheren', route('panel.classrooms.index')]]],
        BlockType::Sponsors => ["De logo's komen uit de lijst met sponsors.", [['Sponsors beheren', route('panel.sponsors.index')]]],
        BlockType::Timeline => ['De momenten komen uit de tijdlijn.', [['Tijdlijn beheren', route('panel.timeline.index')]]],
        BlockType::ContactForm => ['Bezoekers vullen naam, e-mailadres en bericht in. Verberg of verwijder je dit blok, dan kan niemand meer iets sturen.', [['Binnengekomen berichten', route('panel.messages.index')]]],
        BlockType::SignupForm => ['De datum, de frietkarprijs en of de inschrijving open is komen uit de editie, de plekken uit de klaslokalen. Dit blok hoort vast bij deze pagina.', [['Editie aanpassen', route('panel.events.edit', $event)], ['Klaslokalen beheren', route('panel.classrooms.index')]]],
        BlockType::ConfirmationSummary => ['Hier ziet iemand na het inschrijven de datum, de eigen naam en de plek. Dit blok hoort vast bij deze pagina.', []],
        BlockType::CompetitionForm => ['De games komen uit deze editie. Dit blok hoort vast bij deze pagina.', [['Games aanvinken bij de editie', route('panel.events.edit', $event)], ['Games beheren', route('panel.games.index')]]],
        default => null,
    };
    $bodyLabel = $type === BlockType::Hero ? 'Ondertitel' : 'Tekst';
    $markdown = ' Vet: **zo**. Een link: [tekst]('.route('signup.create', absolute: false).'). Een lege regel begint een nieuwe alinea.';
    if ($type === BlockType::LongText) {
        $markdown .= ' Een tussenkop: ## Kop. Een lijstje: elke regel begint met - en een spatie. Een nieuwe regel zonder witregel: sluit de regel ervoor af met \\.';
    }
    $rows = match ($type) {
        BlockType::Hero => 2,
        BlockType::LongText => 24,
        default => 7,
    };
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title">
        <x-button :href="route('panel.pages.preview', [$event, $block->page->value])" variant="secondary small" target="_blank">Voorbeeld bekijken</x-button>
        <x-button :href="route('panel.pages.index', [$event, $block->page->value])" variant="quiet small">Terug naar {{ $block->page->label() }}</x-button>
    </x-panel.page-header>

    <p class="block-editor__edition">
        Pagina {{ $block->page->label() }} van <strong>{{ $event->select_label }}</strong>.
        {{ $event->is_active ? 'Dit is de actieve editie: opslaan staat meteen op de website.' : 'Deze editie staat niet op de website.' }}
        @unless ($block->is_visible)
            <x-panel.badge tone="warning">Verborgen</x-panel.badge>
        @endunless
    </p>

    <x-alert type="warning" :message="$hasDraft ? 'Let op: voor deze pagina staat een concept uit de editor klaar. Sla je hier iets op, dan kun je dat concept niet meer bijwerken.' : null" />
    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />
    @if ($errors->any())
        <x-alert type="error">Er is niets opgeslagen. Kijk bij de velden met een melding. Had je een foto gekozen, kies die dan opnieuw.</x-alert>
    @endif

    <div class="block-editor">
        <form class="panel-form block-editor__form" method="POST" action="{{ route('panel.blocks.update', [$event, $block]) }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            {{-- The first button of the form is what the Enter key presses. --}}
            <button class="block-editor__default" type="submit" name="action" value="save" tabindex="-1" aria-hidden="true">Opslaan</button>

            @if ($sources)
                <div class="block-editor__source panel-form__full">
                    <p class="block-editor__note">{{ $sources[0] }}</p>
                    @foreach ($sources[1] as [$label, $url])
                        <a href="{{ $url }}">{{ $label }}</a>
                    @endforeach
                </div>
            @endif

            @if (in_array('title', $fields, true))
                <x-form.field name="title" :label="$type === BlockType::Hero ? 'Titel' : 'Kop'" :required="$type === BlockType::Hero" class="panel-form__full">
                    <x-form.input :value="$block->title" maxlength="255" />
                </x-form.field>
            @endif
            @if (in_array('body', $fields, true))
                <x-form.field name="body" :label="$bodyLabel" :hint="trim($markdown)" class="panel-form__full">
                    <x-form.textarea :value="$block->body" :rows="$rows" />
                </x-form.field>
            @endif
            @if (in_array('button_url', $fields, true))
                <x-form.field name="button_label" label="Tekst op de knop" hint="Leeg laten voor geen knop.">
                    <x-form.input :value="$block->button_label" maxlength="100" />
                </x-form.field>
                <x-form.field name="button_url" label="Waar de knop heen gaat" :hint="'Een pagina van deze site (zoals '.route('signup.create', absolute: false).') of een https:// adres.'">
                    <x-form.input :value="$block->button_url" maxlength="2048" list="pages" />
                </x-form.field>
            @endif
            @if (in_array('button_label', $fields, true) && ! in_array('button_url', $fields, true))
                <x-form.field name="button_label" label="Tekst op de knop" :hint="'Leeg laten voor '.$type->buttonFallback().'.'" class="panel-form__full">
                    <x-form.input :value="$block->button_label" maxlength="100" />
                </x-form.field>
            @endif
            @if (in_array('image_path', $fields, true))
                <div class="panel-form__full">
                    <x-panel.photo-field :image="$block->image()" :alt="$block->image_alt" :focus="$block->image_focus" :removable="$type !== BlockType::Hero" />
                </div>
            @endif

            @if ($itemLegend)
                <div class="block-editor__items panel-form__full" id="items">
                    <h2 class="block-editor__heading">{{ $itemLegend }}</h2>
                    @error('items')
                        <p class="panel-form__error">{{ $message }}</p>
                    @enderror
                    @if ($type === BlockType::Steps && $items->pluck('icon')->filter()->map->group()->unique()->count() > 1)
                        <x-alert type="warning">De plaatjes komen uit twee verschillende sets. Kies voor alle stappen uit dezelfde set, dat oogt rustiger.</x-alert>
                    @endif

                    @if ($type === BlockType::Photos)
                        <x-form.field name="new_photos[]" for="new_photos" label="Foto's toevoegen" hint="Je kunt er meer tegelijk kiezen, hooguit 20.">
                            <input class="form-image__input" type="file" id="new_photos" name="new_photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="new_photos-hint">
                        </x-form.field>
                        @foreach ($errors->get('new_photos.*') as $messages)
                            <p class="panel-form__error">{{ $messages[0] }}</p>
                        @endforeach
                    @endif

                    @if ($type === BlockType::CallToAction)
                        <p class="block-editor__note">Vanaf 50 aanmeldingen staat deze tekst op de website in plaats van die hierboven. Leeg laten mag.</p>
                        @include('panel.content.blocks.item', ['key' => 0, 'item' => $items->first() ?? new EventBlockItem, 'number' => 1, 'count' => 1])
                    @else
                        @foreach ($items as $item)
                            @include('panel.content.blocks.item', ['key' => $loop->index, 'item' => $item, 'number' => $loop->iteration, 'count' => $loop->count])
                        @endforeach
                        @if ($type !== BlockType::Photos && $items->count() < $type->maxItems())
                            @include('panel.content.blocks.item', ['key' => $items->count(), 'item' => new EventBlockItem, 'number' => $items->count() + 1, 'count' => $items->count()])
                            <div>
                                <x-button variant="secondary small" name="action" value="stay">Opslaan en nog een toevoegen</x-button>
                            </div>
                        @endif
                    @endif
                </div>
            @endif

            <datalist id="pages">
                @foreach (\App\Enums\BlockPage::linkPaths() as $path)
                    <option value="{{ $path }}"></option>
                @endforeach
            </datalist>

            <div class="panel-form__actions block-editor__actions">
                <x-button name="action" value="save">Opslaan</x-button>
                <x-button :href="route('panel.pages.index', [$event, $block->page->value])" variant="quiet">Annuleren</x-button>
            </div>
        </form>

        <aside class="block-editor__help" aria-label="Hulp bij teksten">
            <h2 class="block-editor__heading">Vanzelf ingevuld</h2>
            <p class="block-editor__note">Typ deze woorden in een tekst; op de website staat dan wat er bij deze editie hoort.</p>
            <dl class="block-editor__words">
                @foreach (EditionText::values($event) as $word => $value)
                    <dt class="block-editor__word"><code>{{ $word }}</code></dt>
                    <dd class="block-editor__value">{{ $value }}</dd>
                @endforeach
            </dl>
        </aside>
    </div>
</x-layouts.panel>
