<x-layouts.panel title="Wachtwoord wijzigen">
    <x-panel.page-header :title="'Wachtwoord van '.$user->username" />

    <form class="panel-form" method="POST" action="{{ route('panel.users.password', $user->id) }}">
        @csrf
        @method('PUT')
        <x-form.field name="current_password" label="Je eigen huidige wachtwoord" required class="panel-form__full">
            <x-form.input type="password" autocomplete="current-password" />
        </x-form.field>
        <x-form.field name="password" label="Nieuw wachtwoord" hint="Minimaal 12 tekens." required>
            <x-form.input type="password" autocomplete="new-password" />
        </x-form.field>
        <x-form.field name="password_confirmation" label="Herhaal nieuw wachtwoord" required>
            <x-form.input type="password" autocomplete="new-password" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.settings.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
