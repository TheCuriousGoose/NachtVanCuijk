<x-layouts.panel title="Hotlaps">
    <x-panel.page-header title="Hotlaps">
        @if ($edition)
            <x-button :href="route('panel.hot-laps.create', ['event' => $edition->getKey()])" variant="small"><x-icon name="plus" /> Nieuwe rondetijd</x-button>
        @endif
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    @if ($errors->has('filters'))
        <x-alert type="error" :message="$errors->first('filters')" />
    @endif

    @if ($editions->isEmpty())
        <x-alert>Er is nog geen editie aangemaakt.</x-alert>
    @endif

    <form class="panel-toolbar" method="GET" action="{{ route('panel.hot-laps.index') }}">
        @if ($editions->isNotEmpty())
            <x-panel.filter-select name="event" label="Editie:" :options="$editions" :all="false" :selected="$edition?->getKey()" />
        @endif
        <div class="panel-toolbar__actions">
            <x-button variant="secondary small">Laat zien</x-button>
        </div>
    </form>

    <x-panel.table stack label="Hotlaps" empty="Er zijn nog geen rondetijden voor deze editie." empty-icon="timer" :headers="['Positie', 'Naam en achternaam', 'Rondetijd', 'Acties']">
        @foreach ($hotLaps as $hotLap)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Positie">{{ $loop->iteration }}</td>
                <td class="panel-table__cell" data-label="Naam en achternaam">{{ $hotLap->name }}</td>
                <td class="panel-table__cell" data-label="Rondetijd">{{ $hotLap->formatted_time }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.hot-laps.edit', $hotLap->id)" variant="quiet small">Bewerken</x-button>
                        <x-panel.confirm :id="'delete-'.$hotLap->id" :action="route('panel.hot-laps.destroy', $hotLap->id)" method="DELETE" title="Rondetijd verwijderen?" label="Verwijderen" danger>
                            <p>De tijd van {{ $hotLap->name }} wordt verwijderd.</p>
                        </x-panel.confirm>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
