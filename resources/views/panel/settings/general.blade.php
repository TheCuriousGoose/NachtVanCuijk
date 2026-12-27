<x-layouts.panel title="Algemene instellingen">
    <x-panel.page-header title="Instellingen" />
    <x-panel.settings-tabs />

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />
    @if ($errors->any() && ! $errors->has('email'))
        <x-alert type="error" class="panel-note">Niet opgeslagen. Kijk bij de velden met een melding.</x-alert>
    @endif

    <form class="panel-form" method="POST" action="{{ route('panel.settings.general.update') }}">
        @csrf
        @method('PUT')

        <fieldset class="panel-form__full settings__group">
            <legend class="settings__legend">Organisatie</legend>
            <x-form.field name="organisation_name" label="Naam" hint="Staat bovenaan het tabblad, onderaan de mails en in de onderwerpen." class="settings__full" required>
                <x-form.input :value="$values['organisation_name']" maxlength="100" />
            </x-form.field>
            <x-form.field name="location_name" label="Locatie" hint="Voor nieuwe edities en als een editie niets eigens heeft." required>
                <x-form.input :value="$values['location_name']" maxlength="255" />
            </x-form.field>
            <x-form.field name="location_address" label="Adres" required>
                <x-form.input :value="$values['location_address']" maxlength="255" />
            </x-form.field>
        </fieldset>

        <fieldset class="panel-form__full settings__group">
            <legend class="settings__legend">Contact</legend>
            <x-form.field name="contact_addresses" label="Berichten van de contactpagina naar" hint="Een e-mailadres per regel. Leeg: berichten staan alleen in het panel." class="settings__full">
                <x-form.textarea :value="$values['contact_addresses']" rows="3" maxlength="1000" />
            </x-form.field>
            <x-form.field name="public_email" label="E-mailadres in mails" hint="Staat onderaan elke mail. Leeg: geen adres." class="settings__full">
                <x-form.input type="email" :value="$values['public_email']" maxlength="255" />
            </x-form.field>
        </fieldset>

        <fieldset class="panel-form__full settings__group">
            <legend class="settings__legend">Verzonden mails</legend>
            <x-form.field name="sender_name" label="Naam van de afzender" required>
                <x-form.input :value="$values['sender_name']" maxlength="100" />
            </x-form.field>
            <x-form.field name="reply_to_address" label="Antwoorden gaan naar" hint="Leeg: naar het adres van de afzender.">
                <x-form.input type="email" :value="$values['reply_to_address']" maxlength="255" />
            </x-form.field>
            <p class="settings__fixed settings__full">
                Adres van de afzender: <strong>{{ $senderAddress }}</strong>. Dit staat in de instellingen van de
                server. Mailservers weigeren meestal een ander adres, daarom pas je het hier niet aan.
            </p>
        </fieldset>

        <fieldset class="panel-form__full settings__group">
            <legend class="settings__legend">Links</legend>
            <p class="settings__fixed settings__full">
                Deze links staan op de website en in de mails. Laat een veld leeg om de link weg te halen. In teksten
                van pagina's en mailings kun je <code>{discord}</code>, <code>{instagram}</code>, <code>{facebook}</code>
                en <code>{email}</code> typen.
            </p>
            <x-form.field name="discord_url" label="Discord" class="settings__full">
                <x-form.input type="url" :value="$values['discord_url']" maxlength="255" />
            </x-form.field>
            <x-form.field name="instagram_url" label="Instagram" class="settings__full">
                <x-form.input type="url" :value="$values['instagram_url']" maxlength="255" />
            </x-form.field>
            <x-form.field name="facebook_url" label="Facebook" class="settings__full">
                <x-form.input type="url" :value="$values['facebook_url']" maxlength="255" />
            </x-form.field>
        </fieldset>

        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
        </div>
    </form>

    <h2 class="settings__heading">Testmail</h2>
    <p class="settings__fixed">Controleer na het opslaan hoe een mail eruitziet en of versturen werkt.</p>

    <x-panel.mail-warnings />

    <form class="panel-toolbar" method="POST" action="{{ route('panel.mail.test') }}">
        @csrf
        <x-form.field name="email" label="Stuur een testmail naar" required class="settings__test">
            <x-form.input type="email" autocomplete="email" />
        </x-form.field>
        <x-button variant="secondary"><x-icon name="send" /> Testmail versturen</x-button>
    </form>

    <h2 class="settings__heading">Wachtwoorden en sleutels</h2>
    <p class="settings__fixed">Deze staan in het bestand .env op de server en worden hier nooit getoond.</p>
    <dl class="settings__mail">
        @foreach ($secrets as $term => $isSet)
            <dt class="settings__term">{{ $term }}</dt>
            <dd class="settings__value">{{ $isSet ? 'Ingesteld' : 'Niet ingesteld' }}</dd>
        @endforeach
    </dl>
</x-layouts.panel>
