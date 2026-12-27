<x-layouts.panel title="Tijdlijn">
    <x-panel.page-header title="Tijdlijn">
        <x-button :href="route('panel.timeline.create')" variant="small"><x-icon name="plus" /> Nieuw moment</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />

    <x-panel.table stack label="Tijdlijn" empty="De tijdlijn is nog leeg." empty-icon="history" :headers="['Foto', 'Datum', 'Titel', 'Acties']">
        @foreach ($timelineItems as $item)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Foto">
                    @if ($item->image_path)
                        <span class="panel-thumb"><img class="panel-thumb__image" src="{{ asset($item->image_path) }}" width="56" height="32" loading="lazy" alt=""></span>
                    @else
                        -
                    @endif
                </td>
                <td class="panel-table__cell" data-label="Datum">{{ $item->happened_on->format('d-m-Y') }}</td>
                <td class="panel-table__cell" data-label="Titel">{{ $item->title }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.timeline.edit', $item->id)" variant="quiet small">Bewerken</x-button>
                        <x-panel.confirm :id="'delete-'.$item->id" :action="route('panel.timeline.destroy', $item->id)" method="DELETE" title="Moment verwijderen?" label="Verwijderen" danger>
                            <p>{{ $item->title }} wordt verwijderd.</p>
                        </x-panel.confirm>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
