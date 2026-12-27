@php
    $title = $sponsor->exists ? 'Sponsor bewerken' : 'Nieuwe sponsor';
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <form class="panel-form" method="POST" action="{{ $sponsor->exists ? route('panel.sponsors.update', $sponsor->id) : route('panel.sponsors.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($sponsor->exists)
            @method('PUT')
        @endif
        <x-form.field name="name" label="Naam" required>
            <x-form.input :value="$sponsor->name" maxlength="255" />
        </x-form.field>
        <x-form.field name="website_url" label="Website">
            <x-form.input type="url" :value="$sponsor->website_url" maxlength="255" placeholder="https://" />
        </x-form.field>
        <x-form.field name="logo" label="Logo" :required="! $sponsor->exists" :hint="$sponsor->exists ? 'Kies alleen een bestand als je het logo wilt vervangen.' : null" class="panel-form__full">
            <x-form.image :current="$sponsor->logo_path" alt="Huidig logo" />
        </x-form.field>
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.sponsors.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
