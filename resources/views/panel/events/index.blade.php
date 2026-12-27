<x-layouts.panel title="Edities">
    <x-panel.page-header title="Edities">
        <x-button :href="route('panel.events.create')" variant="small"><x-icon name="plus" /> Nieuwe editie</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="warning" :message="session('warning')" />
    <x-alert type="error" :message="session('error')" />

    <x-panel.table stack label="Edities" empty="Er is nog geen editie aangemaakt." empty-icon="calendar-days" :headers="['Naam', 'Datum', 'Aanmeldingen', 'Status', 'Acties']">
        @foreach ($events as $event)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Naam">{{ $event->name }}</td>
                <td class="panel-table__cell" data-label="Datum">{{ $event->formatted_date }} {{ $event->formatted_time }}</td>
                <td class="panel-table__cell" data-label="Aanmeldingen">{{ $event->signups_count }}</td>
                <td class="panel-table__cell" data-label="Status">
                    <span class="panel-badges">
                    @if ($event->is_active)
                        <x-panel.badge tone="success">Actief</x-panel.badge>
                    @else
                        <x-panel.badge>Niet actief</x-panel.badge>
                    @endif
                    {{-- For an edition that is over and not active, open or closed means nothing any more. --}}
                    @if ($event->is_active || ! $event->hasPassed())
                        @if ($event->signups_open)
                            <x-panel.badge :tone="$event->is_active ? 'success' : 'neutral'">Inschrijving open</x-panel.badge>
                        @else
                            <x-panel.badge tone="warning">Inschrijving gesloten</x-panel.badge>
                        @endif
                    @endif
                    </span>
                </td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.signups.index', ['event' => $event->id])" variant="quiet small">Aanmeldingen</x-button>
                        <x-button :href="route('panel.events.edit', $event->id)" variant="quiet small">Bewerken</x-button>
                        <x-button :href="route('panel.pages.index', $event->id)" variant="quiet small">Pagina's</x-button>
                        @if ($event->is_active || ! $event->hasPassed())
                            @if ($event->signups_open)
                                <x-panel.confirm :id="'close-'.$event->id" :action="route('panel.events.close', $event->id)" title="Inschrijving sluiten?" label="Sluit inschrijving">
                                    <p>Niemand kan zich dan nog inschrijven voor {{ $event->select_label }}. Wie al is ingeschreven, kan zich nog voor competities aanmelden.</p>
                                </x-panel.confirm>
                            @else
                                <x-panel.confirm :id="'open-'.$event->id" :action="route('panel.events.open', $event->id)" title="Inschrijving openen?" label="Open inschrijving">
                                    <p>Voor {{ $event->select_label }} kan weer worden ingeschreven zodra deze editie actief is.</p>
                                </x-panel.confirm>
                            @endif
                        @endif
                        @unless ($event->is_active)
                            <x-panel.confirm :id="'activate-'.$event->id" :action="route('panel.events.activate', $event->id)" title="Editie actief maken?" label="Maak actief">
                                <p>{{ $event->select_label }} wordt de actieve editie. Nieuwe aanmeldingen komen bij deze editie.</p>
                                @unless ($event->signups_open)
                                    <p>De inschrijving voor deze editie is gesloten en blijft dat totdat je haar opent.</p>
                                @endunless
                                @if ($event->hasPassed())
                                    <p>Let op: deze editie ligt in het verleden.</p>
                                @endif
                            </x-panel.confirm>
                            @if ($event->signups_count === 0 && $event->hot_laps_count === 0)
                                <x-panel.confirm :id="'delete-'.$event->id" :action="route('panel.events.destroy', $event->id)" method="DELETE" title="Editie verwijderen?" label="Verwijderen" danger>
                                    <p>{{ $event->select_label }} wordt verwijderd. Dit kan niet ongedaan worden gemaakt.</p>
                                </x-panel.confirm>
                            @endif
                        @endunless
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
