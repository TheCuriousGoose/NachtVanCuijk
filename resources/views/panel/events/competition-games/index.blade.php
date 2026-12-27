<x-layouts.panel title="Games">
    <x-panel.page-header title="Games">
        <x-button :href="route('panel.games.create')" variant="small"><x-icon name="plus" /> Nieuwe game</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    <x-panel.table stack label="Games" empty="Er zijn nog geen games." empty-icon="gamepad-2" :headers="['Afbeelding', 'Titel', 'Acties']">
        @foreach ($games as $game)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Afbeelding"><span class="panel-thumb"><img class="panel-thumb__image" src="{{ asset($game->image_path) }}" width="56" height="32" loading="lazy" alt=""></span></td>
                <td class="panel-table__cell" data-label="Titel">{{ $game->title }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.games.edit', $game->id)" variant="quiet small">Bewerken</x-button>
                        <x-panel.confirm :id="'delete-'.$game->id" :action="route('panel.games.destroy', $game->id)" method="DELETE" title="Game verwijderen?" label="Verwijderen" danger>
                            <p>{{ $game->title }} wordt verwijderd.</p>
                        </x-panel.confirm>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
