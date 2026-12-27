<x-layouts.panel title="Sponsors">
    <x-panel.page-header title="Sponsors">
        <x-button :href="route('panel.sponsors.create')" variant="small"><x-icon name="plus" /> Nieuwe sponsor</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />

    <x-panel.table stack label="Sponsors" empty="Er zijn nog geen sponsors." empty-icon="handshake" :headers="['Logo', 'Naam', 'Website', 'Acties']">
        @foreach ($sponsors as $sponsor)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Logo"><span class="panel-thumb"><img class="panel-thumb__image" src="{{ asset($sponsor->logo_path) }}" width="56" height="32" loading="lazy" alt=""></span></td>
                <td class="panel-table__cell" data-label="Naam">{{ $sponsor->name }}</td>
                <td class="panel-table__cell" data-label="Website">{{ $sponsor->website_url ?? '-' }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.sponsors.edit', $sponsor->id)" variant="quiet small">Bewerken</x-button>
                        <x-panel.confirm :id="'delete-'.$sponsor->id" :action="route('panel.sponsors.destroy', $sponsor->id)" method="DELETE" title="Sponsor verwijderen?" label="Verwijderen" danger>
                            <p>{{ $sponsor->name }} wordt verwijderd.</p>
                        </x-panel.confirm>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
