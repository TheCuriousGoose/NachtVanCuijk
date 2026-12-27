<x-layouts.panel title="Instellingen">
    <x-panel.page-header title="Instellingen" />
    <x-panel.settings-tabs />

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    <x-panel.table stack label="Gebruikers" empty="Geen gebruikers." empty-icon="users" :headers="['Gebruikersnaam', 'Acties']">
        @foreach ($users as $user)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Gebruikersnaam">{{ $user->username }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.users.edit', $user->id)" variant="quiet small">Wachtwoord wijzigen</x-button>
                        @if (! $user->is(auth()->user()) && $users->count() > 1)
                            <div class="panel-confirm">
                                <x-button type="button" variant="quiet small" popovertarget="delete-user-{{ $user->id }}">Verwijderen</x-button>
                                <dialog class="panel-confirm__dialog" id="delete-user-{{ $user->id }}" popover aria-labelledby="delete-user-{{ $user->id }}-title">
                                    <h2 class="panel-confirm__title" id="delete-user-{{ $user->id }}-title">Gebruiker verwijderen?</h2>
                                    <form class="panel-confirm__actions" method="POST" action="{{ route('panel.users.destroy', $user->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <div class="panel-confirm__body">
                                            <p>{{ $user->username }} kan daarna niet meer inloggen. Voer je eigen huidige wachtwoord in om te bevestigen.</p>
                                            <x-form.field name="current_password" for="delete-user-{{ $user->id }}-password" label="Je eigen huidige wachtwoord" required>
                                                <x-form.input type="password" autocomplete="current-password" for="delete-user-{{ $user->id }}-password" />
                                            </x-form.field>
                                        </div>
                                        <x-button type="button" variant="secondary small" popovertarget="delete-user-{{ $user->id }}" popovertargetaction="hide">Annuleren</x-button>
                                        <x-button variant="danger small">Verwijderen</x-button>
                                    </form>
                                </dialog>
                            </div>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>

    <h2 class="settings__heading">E-mail</h2>

    <x-panel.mail-warnings />

    @php
        $technical = ['Mailer', 'Server', 'Mailings per minuut'];
    @endphp
    <dl class="settings__mail">
        @foreach (\Illuminate\Support\Arr::except($mail, $technical) as $term => $value)
            <dt class="settings__term">{{ $term }}</dt>
            <dd class="settings__value">{{ $value }}</dd>
        @endforeach
    </dl>

    <details class="panel-fold">
        <summary class="panel-fold__toggle">Technische gegevens</summary>
        <dl class="settings__mail">
            @foreach (\Illuminate\Support\Arr::only($mail, $technical) as $term => $value)
                <dt class="settings__term">{{ $term }}</dt>
                <dd class="settings__value">{{ $value }}</dd>
            @endforeach
            <dt class="settings__term">Planner</dt>
            <dd class="settings__value">{{ $schedulerRun ? 'Liep voor het laatst op '.$schedulerRun->format('d-m-Y H:i') : 'Heeft nog niet gelopen' }}</dd>
        </dl>
    </details>

    <form class="panel-toolbar" method="POST" action="{{ route('panel.mail.test') }}">
        @csrf
        <x-form.field name="email" label="Stuur een testmail naar" required class="settings__test">
            <x-form.input type="email" autocomplete="email" />
        </x-form.field>
        <x-button variant="secondary"><x-icon name="send" /> Testmail versturen</x-button>
    </form>

    <h2 class="settings__heading">Gebruiker toevoegen</h2>

    <form class="panel-form" method="POST" action="{{ route('panel.users.store') }}">
        @csrf
        <x-form.field name="name" label="Naam" required>
            <x-form.input autocomplete="name" />
        </x-form.field>
        <x-form.field name="username" label="Gebruikersnaam" required>
            <x-form.input autocomplete="off" />
        </x-form.field>
        <x-form.field name="password" label="Wachtwoord" hint="Minimaal 12 tekens." required>
            <x-form.input type="password" autocomplete="new-password" />
        </x-form.field>
        <x-form.field name="password_confirmation" label="Herhaal wachtwoord" required>
            <x-form.input type="password" autocomplete="new-password" />
        </x-form.field>
        <x-form.field name="current_password" label="Je eigen huidige wachtwoord" required class="panel-form__full">
            <x-form.input type="password" autocomplete="current-password" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button><x-icon name="plus" /> Toevoegen</x-button>
        </div>
    </form>
</x-layouts.panel>
