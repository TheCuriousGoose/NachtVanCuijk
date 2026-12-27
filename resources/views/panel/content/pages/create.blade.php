<x-layouts.panel title="Nieuwe pagina">
    <x-panel.page-header title="Nieuwe pagina">
        <x-button :href="route('panel.pages.index', $event)" variant="quiet small">Terug</x-button>
    </x-panel.page-header>

    <p class="panel-note">Je maakt de pagina voor {{ $event->select_label }} en opent hem daarna in de editor. Bezoekers zien hem pas als er iets op staat dat je op de website hebt gezet.</p>

    <form class="panel-form" method="POST" action="{{ route('panel.pages.store', $event) }}">
        @csrf
        <x-form.field name="title" label="Titel" class="panel-form__full" required>
            <x-form.input maxlength="100" data-address-title autofocus />
        </x-form.field>
        <x-form.field name="slug" label="Adres" class="panel-form__full" :hint="'Achter '.request()->getHost().'/. Laat leeg om het van de titel te maken.'">
            <x-form.input maxlength="80" autocapitalize="none" spellcheck="false" data-address />
        </x-form.field>
        @if ($copies->isNotEmpty())
            <x-form.field name="start" label="Beginnen met" class="panel-form__full">
                <x-form.select :options="$copies->all()" placeholder="Een lege pagina" />
            </x-form.field>
        @endif
        <fieldset class="panel-form__full page-list__places">
            <legend class="panel-form__legend">Meteen een link maken</legend>
            @if ($menuFull)
                <p class="page-list__full">Het menu is vol.</p>
            @else
                <x-form.checkbox name="menu" label="Zet in het menu" />
            @endif
            @if ($footerFull)
                <p class="page-list__full">De footer is vol.</p>
            @else
                <x-form.checkbox name="footer" label="Zet in de footer" />
            @endif
        </fieldset>
        <div class="panel-form__actions">
            <x-button>Maak de pagina</x-button>
            <x-button :href="route('panel.pages.index', $event)" variant="quiet">Annuleren</x-button>
        </div>
    </form>

    @push('scripts')
        @vite('resources/js/page-slug.js')
    @endpush
</x-layouts.panel>
