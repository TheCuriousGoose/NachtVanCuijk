@php
    $isNew = ! $signup->exists;
    $title = $isNew ? 'Inschrijving toevoegen' : 'Inschrijving bewerken';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />
    @if ($errors->has('error'))
        <x-alert type="error" :message="$errors->first('error')" />
    @endif

    @if ($event === null)
        <x-alert>Er is geen editie om een inschrijving aan toe te voegen.</x-alert>
    @else
        <x-alert type="info" class="panel-note">Deze inschrijving hoort bij {{ $event->select_label }}.</x-alert>

        <form class="panel-form" method="POST" action="{{ $isNew ? route('panel.signups.store') : route('panel.signups.save', $signup->id) }}">
            @csrf
            @unless ($isNew)
                @method('PUT')
            @endunless
            @foreach ($back as $key => $value)
                <input type="hidden" name="return[{{ $key }}]" value="{{ $value }}">
            @endforeach

            <x-form.field name="first_name" label="Voornaam" required>
                <x-form.input :value="$signup->first_name" autocomplete="given-name" />
            </x-form.field>
            <x-form.field name="last_name" label="Achternaam" required>
                <x-form.input :value="$signup->last_name" autocomplete="family-name" />
            </x-form.field>
            <x-form.field name="student_number" label="Leerlingnummer" required>
                <x-form.input :value="$signup->student_number" />
            </x-form.field>
            <x-form.field name="email" label="E-mail" required>
                <x-form.input type="email" :value="$signup->email" autocomplete="email" />
            </x-form.field>
            <x-form.field name="visitor" label="Bezoeker" required>
                <x-form.select data-visitor-select :options="['1' => 'Ja', '0' => 'Nee']" :selected="$signup->is_visitor" />
            </x-form.field>
            <x-form.field name="snack_car" label="Frietkar" required>
                <x-form.select :options="['1' => 'Ja', '0' => 'Nee']" :selected="$signup->wants_snack_car" />
            </x-form.field>
            <div class="panel-form__full" data-classroom-field>
                <x-form.field name="classroom_id" label="Klaslokaal" hint="Verplicht voor een deelnemer, leeg voor een bezoeker.">
                    <x-form.select :options="$classrooms" :selected="$signup->classroom_id" />
                </x-form.field>
                <x-form.checkbox name="override_full" value="1" label="Toch plaatsen in vol lokaal" />
            </div>
            @if ($games->isNotEmpty())
                <fieldset class="panel-form__full">
                    <legend class="panel-form__legend">Competities</legend>
                    <input type="hidden" name="games" value="">
                    <div class="panel-form__checks">
                        @foreach ($games as $game)
                            <x-form.checkbox name="games[]" :value="$game->id" :label="$game->title" :checked="$signup->exists && $signup->competitionGames->contains($game->id)" />
                        @endforeach
                    </div>
                    @error('games.*')
                        <p class="panel-form__error">{{ $message }}</p>
                    @enderror
                </fieldset>
            @endif
            <x-form.checkbox name="is_present" value="1" label="Aanwezig" :checked="$signup->is_present" />
            <x-form.checkbox name="has_paid_snack_car" value="1" label="Frietkar betaald" :checked="$signup->has_paid_snack_car" />

            <div class="panel-form__actions">
                <x-button>Opslaan</x-button>
                <x-button :href="route('panel.signups.index', $back)" variant="quiet">Annuleren</x-button>
            </div>
        </form>
    @endif

    @unless ($isNew)
        <section class="signup-list__mail" aria-labelledby="signup-mail">
            <h2 class="signup-list__mail-heading" id="signup-mail">Bevestigingsmail</h2>
            <p class="signup-list__mail-status">
                @if ($signup->confirmation_failed_at)
                    <x-panel.badge tone="warning">Mislukt</x-panel.badge>
                    op {{ $signup->confirmation_failed_at->format('d-m-Y H:i') }}
                @elseif ($signup->confirmation_sent_at)
                    <x-panel.badge tone="success">Verstuurd</x-panel.badge>
                    op {{ $signup->confirmation_sent_at->format('d-m-Y H:i') }}
                @else
                    <x-panel.badge>Niet verstuurd</x-panel.badge>
                @endif
            </p>
            <p class="signup-list__mail-status">
                @if ($optedOut)
                    Dit adres is uitgeschreven voor mailings.
                @else
                    Wil op de hoogte blijven: {{ $signup->wants_updates ? 'ja' : 'nee' }}.
                @endif
            </p>
            <form method="POST" action="{{ route('panel.signups.confirmation', $signup->id) }}">
                @csrf
                <x-button variant="secondary small"><x-icon name="send" /> {{ $signup->confirmation_sent_at || $signup->confirmation_failed_at ? 'Opnieuw versturen' : 'Nu versturen' }}</x-button>
            </form>
            <p class="signup-list__mail-hint">De mail gaat naar het opgeslagen adres. Sla een wijziging dus eerst op.</p>
        </section>

        <div class="panel-remove">
            <x-panel.confirm :id="'delete-'.$signup->id" :action="route('panel.signups.destroy', ['signup' => $signup->id, 'return' => $back])" method="DELETE" title="Inschrijving verwijderen?" label="Verwijderen" icon="trash-2" trigger="danger small" danger>
                <p>De inschrijving van {{ $signup->first_name }} {{ $signup->last_name }} wordt verwijderd, met de competitie-inschrijvingen. Ook naam en e-mailadres bij verzonden mailings worden gewist.</p>
            </x-panel.confirm>
        </div>
    @endunless
</x-layouts.panel>
