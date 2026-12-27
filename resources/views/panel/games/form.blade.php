@php
    $title = $game->exists ? 'Game bewerken' : 'Nieuwe game';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <form class="panel-form" method="POST" action="{{ $game->exists ? route('panel.games.update', $game->id) : route('panel.games.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($game->exists)
            @method('PUT')
        @endif
        <x-form.field name="title" label="Titel" required class="panel-form__full">
            <x-form.input :value="$game->title" maxlength="255" />
        </x-form.field>
        <x-form.field name="image" label="Afbeelding" :required="! $game->exists" hint="Het liefst liggend (16:9); andere verhoudingen worden bijgesneden." class="panel-form__full">
            <x-form.image :current="$game->image_path" alt="Huidige afbeelding" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.games.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
