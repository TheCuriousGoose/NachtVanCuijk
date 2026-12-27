@php
    $title = $mailing->exists ? 'Mailing bewerken' : 'Nieuwe mailing';
    $bodyInvalid = $errors->has('body');
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <form class="panel-form" method="POST" action="{{ $mailing->exists ? route('panel.mailings.update', $mailing->id) : route('panel.mailings.store') }}">
        @csrf
        @if ($mailing->exists)
            @method('PUT')
        @endif
        <x-form.field name="audience" label="Doelgroep" required>
            <x-form.select :options="$audiences" :selected="$mailing->audience->value" :placeholder="false" />
        </x-form.field>
        <x-form.field name="event_id" label="Editie" hint='Alleen nodig bij "Eén editie".'>
            <x-form.select :options="$events" :selected="$mailing->event_id" />
        </x-form.field>
        <x-form.checkbox class="panel-form__full" name="exclude_current" label="Sla over wie al voor de huidige editie is ingeschreven" :checked="$mailing->exclude_current" />

        <x-form.field name="subject" label="Onderwerp" required class="panel-form__full">
            <x-form.input :value="$mailing->subject" maxlength="200" />
        </x-form.field>
        <div class="form-field panel-form__full">
            <label class="form-field__label" for="body">Tekst<span class="form-field__required">(verplicht)</span></label>
            <p class="form-field__hint" id="body-hint">
                Markdown: <code>**vet**</code>, <code>[tekst](https://...)</code>, <code>- lijst</code>.
                Deze woorden worden ingevuld: <code>{voornaam}</code>@foreach (array_keys(\App\Support\Content\EventPlaceholders::PLACEHOLDERS) as $word), <code>{{ $word }}</code>@endforeach.
            </p>
            <textarea class="form-input form-input--area mailing-form__body" id="body" name="body" rows="12" maxlength="20000" required aria-describedby="body-hint{{ $bodyInvalid ? ' body-error' : '' }}" @if ($bodyInvalid) aria-invalid="true" @endif>{{ old('body', $mailing->body) }}</textarea>
            @error('body')
                <span class="form-field__error" id="body-error">{{ $message }}</span>
            @enderror
        </div>
        <x-form.field name="button_label" label="Knoptekst" hint="Leeg laten voor geen knop.">
            <x-form.input :value="$mailing->button_label" maxlength="100" />
        </x-form.field>
        <x-form.field name="button_url" label="Knoplink" hint="Een adres, of een pagina van de website zoals /inschrijven.">
            <x-form.input inputmode="url" autocapitalize="none" spellcheck="false" :value="$mailing->button_url" maxlength="2048" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Concept opslaan</x-button>
            <x-button :href="$mailing->exists ? route('panel.mailings.show', $mailing->id) : route('panel.mailings.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
