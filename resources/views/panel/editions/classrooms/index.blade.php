<x-layouts.panel title="Klaslokalen">
    <x-panel.page-header title="Klaslokalen">
        <x-button :href="route('panel.classrooms.create')" variant="small"><x-icon name="plus" /> Nieuw klaslokaal</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="warning" :message="session('warning')" />
    <x-alert type="error" :message="session('error')" />

    <x-alert type="info">
        Klaslokalen worden door alle edities gedeeld.
        @if ($edition)
            De kolom Bezet telt de inschrijvingen van {{ $edition->select_label }}.
        @endif
    </x-alert>

    <x-panel.table stack label="Klaslokalen" empty="Er zijn nog geen klaslokalen." empty-icon="door-open" :headers="['Lokaal', 'Plekken', 'Bezet', 'Acties']">
        @foreach ($classrooms as $classroom)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Lokaal">{{ $classroom->number }}</td>
                <td class="panel-table__cell" data-label="Plekken">{{ $classroom->capacity }}</td>
                <td class="panel-table__cell" data-label="Bezet">{{ $edition ? $classroom->signups_count : '-' }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.classrooms.edit', $classroom->id)" variant="quiet small">Bewerken</x-button>
                        @if ($classroom->total_signups_count === 0)
                            <x-panel.confirm :id="'delete-'.$classroom->id" :action="route('panel.classrooms.destroy', $classroom->id)" method="DELETE" title="Klaslokaal verwijderen?" label="Verwijderen" danger>
                                <p>Klaslokaal {{ $classroom->number }} wordt verwijderd.</p>
                            </x-panel.confirm>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
