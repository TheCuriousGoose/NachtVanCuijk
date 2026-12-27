@php
    use App\Services\Settings\SiteMenu;

    $full = $headerItems->count() >= SiteMenu::HEADER_MAX;
    [$kind, $target] = explode(':', (string) session('menu_focus')) + ['', ''];
    $at = fn (string $place, mixed $id = '') => $kind === $place && $target === (string) $id;
@endphp
<x-layouts.panel title="Menu en footer">
    <x-panel.page-header title="Menu en footer">
        <x-button :href="route('home')" variant="quiet small" target="_blank">Website bekijken</x-button>
    </x-panel.page-header>

    <p class="menu-editor__intro">Deze links staan op elke pagina van de website, los van de editie. Wat je hier opslaat staat meteen online.</p>

    <x-alert type="success" :message="session('menu_focus') === null ? session('success') : null" />
    <x-alert type="error" :message="session('error')" />
    @if ($errors->any())
        <x-alert type="error">Niet opgeslagen. Kijk bij de velden met een melding.</x-alert>
    @endif

    <h2 class="menu-editor__heading">Menu bovenaan</h2>
    <x-panel.menu-items :items="$headerItems" label="Menu bovenaan" />
    <div class="menu-editor__add">
        @if ($full)
            <p class="menu-editor__note">Het menu is vol ({{ SiteMenu::HEADER_MAX }} links). Verwijder er een om iets toe te voegen.</p>
        @else
            <x-button :href="route('panel.menu.create')" variant="secondary small" :autofocus="$at('add', 'header')"><x-icon name="plus" /> Link in het menu</x-button>
        @endif
        @if ($at('add', 'header'))
            <span class="menu-editor__done" role="status">{{ session('success') }}</span>
        @endif
    </div>

    <h2 class="menu-editor__heading">Paarse knop</h2>
    <form class="panel-form" method="POST" action="{{ route('panel.menu.button') }}">
        @csrf
        @method('PUT')
        <x-form.checkbox name="enabled" label="Toon de knop rechts naast het menu" :checked="$button['enabled']" class="panel-form__full" />
        <x-form.field name="label" label="Tekst op de knop" class="panel-form__full" required>
            <x-form.input :value="$button['label']" maxlength="30" />
        </x-form.field>
        <x-panel.menu-link-field :link="$button['link']" />
        @if (\App\Support\Settings\MenuLink::problem($button['link']) !== null)
            <p class="menu-editor__note panel-form__full">De knop is nu niet te zien: {{ lcfirst(\App\Support\Settings\MenuLink::problem($button['link'])) }}.</p>
        @endif
        <div class="panel-form__actions">
            <x-button :autofocus="$at('button')">Knop opslaan</x-button>
            @if ($at('button'))
                <span class="menu-editor__done" role="status">{{ session('success') }}</span>
            @endif
        </div>
    </form>

    <h2 class="menu-editor__heading">Footer</h2>
    <p class="menu-editor__intro">Links staat altijd het logo met het adres van de editie. Daarnaast passen {{ SiteMenu::COLUMN_MAX }} kolommen.</p>

    @foreach ($columns as $column)
        @php($title = filled($column->heading) ? $column->heading : 'zonder kop')
        <section class="menu-editor__column" aria-labelledby="menu-column-{{ $column->id }}">
            <h3 class="menu-editor__subheading" id="menu-column-{{ $column->id }}">Kolom {{ $loop->iteration }}: {{ $title }}</h3>
            <form class="panel-toolbar" method="POST" action="{{ route('panel.menu.columns.update', $column) }}">
                @csrf
                @method('PUT')
                <div class="form-field menu-editor__field">
                    <label class="form-field__label" for="heading-{{ $column->id }}">Kop boven de kolom (mag leeg)</label>
                    <input class="form-input" type="text" id="heading-{{ $column->id }}" name="heading" value="{{ $column->heading }}" maxlength="40">
                </div>
                <x-button variant="secondary" :autofocus="$at('column', $column->id)" :aria-label="'Kop opslaan van kolom '.$loop->iteration">Kop opslaan</x-button>
                @if ($at('column', $column->id))
                    <span class="menu-editor__done" role="status">{{ session('success') }}</span>
                @endif
            </form>

            <x-panel.menu-items :items="$column->items" :label="'Links van kolom '.$loop->iteration" />

            <div class="menu-editor__add">
                @if ($column->items->count() >= SiteMenu::COLUMN_LINKS_MAX)
                    <p class="menu-editor__note">Deze kolom is vol ({{ SiteMenu::COLUMN_LINKS_MAX }} links).</p>
                @else
                    <x-button :href="route('panel.menu.create', ['column' => $column->id])" variant="secondary small" :autofocus="$at('add', $column->id)" :aria-label="'Link in kolom '.$loop->iteration"><x-icon name="plus" /> Link in deze kolom</x-button>
                @endif
                <x-panel.confirm :id="'delete-column-'.$column->id" :action="route('panel.menu.columns.destroy', $column)" method="DELETE" title="Kolom verwijderen?" label="Kolom verwijderen" danger>
                    <p>Kolom {{ $loop->iteration }} wordt met al zijn links verwijderd.</p>
                </x-panel.confirm>
                @if ($at('add', $column->id))
                    <span class="menu-editor__done" role="status">{{ session('success') }}</span>
                @endif
            </div>
        </section>
    @endforeach

    @if ($columns->count() < SiteMenu::COLUMN_MAX)
        <form class="menu-editor__add" method="POST" action="{{ route('panel.menu.columns.store') }}">
            @csrf
            <x-button variant="secondary small" :autofocus="$at('columns')"><x-icon name="plus" /> Kolom toevoegen</x-button>
            @if ($at('columns'))
                <span class="menu-editor__done" role="status">{{ session('success') }}</span>
            @endif
        </form>
    @endif

    <h3 class="menu-editor__subheading">Tekst helemaal onderaan</h3>
    <form class="panel-toolbar" method="POST" action="{{ route('panel.menu.copyright') }}">
        @csrf
        @method('PUT')
        <x-form.field name="copyright" label="Tekst (leeg: geen tekst)" class="menu-editor__field">
            <x-form.input :value="$copyright" maxlength="200" />
        </x-form.field>
        <x-button variant="secondary" :autofocus="$at('copyright')">Tekst opslaan</x-button>
        @if ($at('copyright'))
            <span class="menu-editor__done" role="status">{{ session('success') }}</span>
        @endif
    </form>
</x-layouts.panel>
