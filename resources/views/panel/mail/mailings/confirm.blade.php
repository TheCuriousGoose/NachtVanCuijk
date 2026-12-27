<x-layouts.panel title="Mailing versturen">
    <x-panel.page-header title="Mailing versturen" />

    <x-alert type="error" :message="session('error')" />
    <x-panel.mail-warnings />

    @if ($edition === null)
        <x-alert type="warning" class="panel-note">Er is geen actieve editie: <code>{datum}</code> wordt "Datum volgt" en de andere woorden krijgen de standaardwaarden.</x-alert>
    @elseif ($edition->hasPassed())
        <x-alert type="warning" class="panel-note">De actieve editie ({{ $edition->select_label }}) is al geweest. Zet eerst de nieuwe editie actief als de mail die moet aankondigen.</x-alert>
    @endif

    <dl class="mailing__summary">
        <dt class="mailing__term">Onderwerp</dt>
        <dd class="mailing__value">{{ $mailing->subject }}</dd>
        <dt class="mailing__term">Doelgroep</dt>
        <dd class="mailing__value">{{ $audience }}. Uitgeschreven adressen krijgen niets.</dd>
        <dt class="mailing__term">Aantal ontvangers</dt>
        <dd class="mailing__value mailing__value--count">{{ $count }}</dd>
    </dl>

    @if ($count === 0)
        <x-alert class="panel-note">Er is niemand om naar te versturen.</x-alert>
        <x-button :href="route('panel.mailings.show', $mailing->id)" variant="secondary">Terug</x-button>
    @else
        <form class="panel-form" method="POST" action="{{ route('panel.mailings.send', $mailing->id) }}">
            @csrf
            <input type="hidden" name="count" value="{{ $count }}">
            <input type="hidden" name="content" value="{{ $content }}">
            <x-form.field name="confirmation" :label="'Typ '.$count.' om te bevestigen'" hint="Versturen kan niet ongedaan worden gemaakt." required class="panel-form__full">
                <x-form.input inputmode="numeric" autocomplete="off" />
            </x-form.field>
            <div class="panel-form__actions">
                <x-button><x-icon name="send" /> Nu versturen</x-button>
                <x-button :href="route('panel.mailings.show', $mailing->id)" variant="quiet">Annuleren</x-button>
            </div>
        </form>
    @endif
</x-layouts.panel>
