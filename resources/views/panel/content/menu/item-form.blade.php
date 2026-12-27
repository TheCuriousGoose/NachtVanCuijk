@php
    $isNew = ! $item->exists;
    $title = $isNew ? ($column === null ? 'Link in het menu' : 'Link in de footer') : 'Link bewerken';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title">
        <x-button :href="route('panel.menu.index')" variant="quiet small">Terug</x-button>
    </x-panel.page-header>

    <x-alert type="error" :message="session('error')" />

    <form class="panel-form" method="POST" action="{{ $isNew ? route('panel.menu.store') : route('panel.menu.update', $item) }}">
        @csrf
        @if ($isNew)
            <input type="hidden" name="menu" value="{{ $column === null ? 'header' : 'footer' }}">
            @if ($column !== null)
                <input type="hidden" name="column" value="{{ $column->id }}">
            @endif
        @else
            @method('PUT')
        @endif
        <x-form.field name="label" label="Tekst van de link" class="panel-form__full" required>
            <x-form.input :value="$item->label" maxlength="30" />
        </x-form.field>
        <x-panel.menu-link-field :link="$item->link" />
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.menu.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
