@php
    $title = $item->exists ? 'Moment bewerken' : 'Nieuw moment';
    $descriptionInvalid = $errors->has('description');
@endphp
<x-layouts.panel :title="$title">
    <x-panel.page-header :title="$title" />

    <form class="panel-form" method="POST" action="{{ $item->exists ? route('panel.timeline.update', $item->id) : route('panel.timeline.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($item->exists)
            @method('PUT')
        @endif
        <x-form.field name="title" label="Titel" required>
            <x-form.input :value="$item->title" maxlength="255" />
        </x-form.field>
        <x-form.field name="happened_on" label="Datum" required>
            <x-form.input type="date" :value="$item->happened_on" />
        </x-form.field>
        <x-form.field name="description" label="Tekst" class="panel-form__full">
            <textarea class="form-input form-input--area" id="description" name="description" rows="5" maxlength="5000" @if ($descriptionInvalid) aria-invalid="true" aria-describedby="description-error" @endif>{{ old('description', $item->description) }}</textarea>
        </x-form.field>
        <x-form.field name="image" label="Foto" hint="Het liefst liggend; de foto wordt op de website bijgesneden." class="panel-form__full">
            <x-form.image :current="$item->image_path" alt="Huidige foto" />
        </x-form.field>
        @if ($item->image_path)
            <x-form.checkbox name="remove_image" label="Foto verwijderen" class="panel-form__full" />
        @endif
        <div class="panel-form__actions">
            <x-button>Opslaan</x-button>
            <x-button :href="route('panel.timeline.index')" variant="quiet">Annuleren</x-button>
        </div>
    </form>
</x-layouts.panel>
