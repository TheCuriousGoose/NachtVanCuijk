@php
    $title = $event->exists ? 'Editie bewerken' : 'Nieuwe editie';
    $gamesError = $errors->first('games') ?: $errors->first('games.*');
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <form class="panel-form" method="POST" action="{{ $event->exists ? route('panel.events.update', $event->id) : route('panel.events.store') }}">
        @csrf
        @if ($event->exists)
            @method('PUT')
        @endif
        <x-form.field name="name" label="Naam" required class="panel-form__full">
            <x-form.input :value="$event->name" maxlength="255" />
        </x-form.field>
        <x-form.field name="starts_at" label="Datum en tijd" required>
            <x-form.input type="datetime-local" :value="$event->starts_at" />
        </x-form.field>
        <x-form.field name="end_time" label="Eindtijd" hint="De eerstvolgende keer na de start. Leeg: 7:00 de volgende ochtend.">
            <x-form.input type="time" :value="$event->ends_at?->format('H:i')" />
        </x-form.field>
        <x-form.field name="location_name" label="Locatie">
            <x-form.input :value="$event->location_name" maxlength="255" />
        </x-form.field>
        <x-form.field name="location_address" label="Adres">
            <x-form.input :value="$event->location_address" maxlength="255" />
        </x-form.field>
        {{-- A text field: a number field drops "7,50" in some browsers. --}}
        <x-form.field name="snack_car_price" label="Prijs van de frietkar (€)" required>
            <x-form.input inputmode="decimal" :value="number_format((float) $event->snack_car_price, 2, ',', '')" />
        </x-form.field>
        @unless ($event->exists)
            <x-form.field name="copy_pages_from" label="Pagina's overnemen van" hint="Teksten en foto's van de website. Je krijgt een eigen kopie: aanpassen verandert de andere editie niet." class="panel-form__full">
                <x-form.select :options="$pageSources" :selected="$pageSource" :placeholder="false" />
            </x-form.field>
        @endunless
        <fieldset class="panel-form__full" @if ($gamesError) aria-describedby="games-error" @endif>
            <legend class="panel-form__legend">Games</legend>
            <div class="panel-form__checks">
                @forelse ($games as $game)
                    <x-form.checkbox name="games[]" :value="$game->id" :label="$game->title" :checked="in_array($game->id, $selectedGames, true)" />
                @empty
                    <p>Er zijn nog geen games.</p>
                @endforelse
            </div>
            @if ($gamesError)
                <p class="panel-form__error" id="games-error">{{ $gamesError }}</p>
            @endif
        </fieldset>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.events.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
