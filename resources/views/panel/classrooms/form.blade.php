@php
    $title = $classroom->exists ? 'Klaslokaal bewerken' : 'Nieuw klaslokaal';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <x-alert type="info">Klaslokalen worden door alle edities gedeeld. Een wijziging geldt voor elke editie.</x-alert>

    <form class="panel-form" method="POST" action="{{ $classroom->exists ? route('panel.classrooms.update', $classroom->id) : route('panel.classrooms.store') }}">
        @csrf
        @if ($classroom->exists)
            @method('PUT')
        @endif
        <x-form.field name="number" label="Lokaalnummer" required>
            <x-form.input :value="$classroom->number" maxlength="50" />
        </x-form.field>
        <x-form.field name="capacity" label="Aantal plekken" required>
            <x-form.input type="number" min="0" max="1000" step="1" inputmode="numeric" :value="$classroom->capacity" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.classrooms.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
