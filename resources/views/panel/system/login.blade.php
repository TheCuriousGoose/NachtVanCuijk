<x-layouts.panel-guest title="Inloggen">
    <form class="login__form" method="POST" action="{{ route('panel.login') }}">
        @csrf
        <h1 class="login__title">Inloggen</h1>
        <x-alert type="error" :message="session('expired')" />
        <x-form.field name="username" label="Gebruikersnaam">
            <x-form.input autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus />
        </x-form.field>
        <x-form.field name="password" label="Wachtwoord">
            <x-form.input type="password" autocomplete="current-password" required />
        </x-form.field>
        <x-button variant="block">Inloggen</x-button>
    </form>
</x-layouts.panel-guest>
