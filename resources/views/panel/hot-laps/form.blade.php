@php
    $isNew = ! $hotLap->exists;
    $title = $isNew ? 'Rondetijd toevoegen' : 'Rondetijd bewerken';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    @if ($edition)
        <x-alert type="info" class="panel-note">Deze rondetijd hoort bij {{ $edition->select_label }}.</x-alert>
    @endif

    <form class="panel-form" method="POST" action="{{ $isNew ? route('panel.hot-laps.store') : route('panel.hot-laps.update', $hotLap->id) }}">
        @csrf
        @unless ($isNew)
            @method('PUT')
        @endunless
        @if ($isNew && $edition)
            <input type="hidden" name="event" value="{{ $edition->getKey() }}">
        @endif

        <x-form.field name="name" label="Voornaam en achternaam" required class="panel-form__full">
            <x-form.input :value="$hotLap->name" maxlength="255" />
        </x-form.field>
        <x-form.field name="time" label="Rondetijd" hint="Als m:ss:ms, bijvoorbeeld 1:16:330." required>
            <x-form.input :value="$isNew ? '' : $hotLap->formatted_time" placeholder="1:16:330" inputmode="decimal" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.hot-laps.index', ['event' => $edition?->getKey()])" variant="quiet">Annuleren</x-button>
        </div>
    </form>

    @unless ($isNew)
        <div class="panel-remove">
            <x-panel.confirm :id="'delete-'.$hotLap->id" :action="route('panel.hot-laps.destroy', $hotLap->id)" method="DELETE" title="Rondetijd verwijderen?" label="Verwijderen" icon="trash-2" trigger="danger small" danger>
                <p>De tijd van {{ $hotLap->name }} wordt verwijderd.</p>
            </x-panel.confirm>
        </div>
    @endunless
</x-layouts.panel>
