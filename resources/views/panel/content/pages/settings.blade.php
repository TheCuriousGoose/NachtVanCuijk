<x-layouts.panel :title="'Instellingen van '.$label">
    <x-panel.page-header :title="'Instellingen van '.$label">
        <x-button :href="route('panel.pages.index', $event)" variant="quiet small">Terug</x-button>
    </x-panel.page-header>

    <x-alert type="error" :message="session('error')" />

    <form class="panel-form" method="POST" action="{{ route('panel.pages.update', [$event, $key]) }}">
        @csrf
        @method('PUT')
        <x-form.field name="title" label="Titel" class="panel-form__full" hint="Staat in het tabblad van de browser en in de lijst met pagina's." required>
            <x-form.input :value="$label" maxlength="100" />
        </x-form.field>
        @if ($standard)
            <div class="panel-form__full">
                <p class="panel-form__legend">Adres</p>
                <p class="page-list__fixed"><x-icon name="lock" /> {{ $path }} hoort vast bij de site.</p>
            </div>
        @else
            <x-form.field name="slug" label="Adres" class="panel-form__full" :hint="'Achter '.request()->getHost().'/. Verander je het, dan stuurt het oude adres door naar het nieuwe.'" required>
                <x-form.input :value="$slug" maxlength="80" autocapitalize="none" spellcheck="false" />
            </x-form.field>
        @endif
        <x-form.field name="description" label="Omschrijving" class="panel-form__full"
            :hint="'Voor zoekmachines en gedeelde links, ongeveer 150 tekens.'.($fallback === null ? '' : ' Leeg: '.$fallback)">
            <x-form.textarea :value="$description" rows="3" maxlength="300" />
        </x-form.field>
        @if ($canHide)
            <div class="panel-form__full">
                <x-form.checkbox name="visible" label="Zichtbaar op de website" :checked="! $hidden" />
                <p class="page-list__full">Geldt voor {{ $event->select_label }}.</p>
            </div>
        @endif
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.editor.show', [$event, $key])" variant="secondary">Inhoud bewerken</x-button>
            <x-button :href="route('panel.pages.index', $event)" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
