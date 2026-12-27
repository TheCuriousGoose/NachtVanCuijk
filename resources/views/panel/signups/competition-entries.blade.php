<x-layouts.panel title="Competities">
    <x-panel.page-header title="Competities" />

    <x-alert type="success" :message="session('success')" />
    @if ($errors->has('filters'))
        <x-alert type="error" :message="$errors->first('filters')" />
    @endif

    <x-panel.other-event-notice :event="$otherEvent" route="panel.competitions.index" />

    @if ($event === null)
        <x-alert>Er is nog geen editie aangemaakt.</x-alert>
    @else
        @if ($game === null)
            <x-alert>Deze editie heeft geen games. <a href="{{ route('panel.events.edit', $event->id) }}">Kies de games bij de editie.</a></x-alert>
        @else
            <x-panel.tabs label="Games" :tabs="$games->mapWithKeys(fn ($choice) => [
                $choice->title.' ('.$choice->players_count.')' => [route('panel.competitions.index', ['event' => $event->id, 'game' => $choice->id]), $choice->is($game)],
            ])->all()" />

            <h2 class="competition-entries__heading">{{ $game->title }}</h2>

            <form class="panel-toolbar" method="POST" action="{{ route('panel.competitions.entries.store', $game->id) }}">
                @csrf
                <x-form.field name="signup_id" label="Iemand toevoegen" class="competition-entries__add">
                    <x-form.select :options="$candidates" placeholder="Kies een inschrijving" required />
                </x-form.field>
                <x-button variant="secondary"><x-icon name="plus" /> Toevoegen</x-button>
            </form>

            <x-panel.table stack :label="'Deelnemers '.$game->title" empty="Nog niemand doet mee." empty-icon="trophy" :paginator="$players"
                :noun="['deelnemer', 'deelnemers']" :headers="['Naam', 'Lokaal', 'Leerlingnummer', 'Acties']">
                @foreach ($players as $signup)
                    <tr class="panel-table__row">
                        <td class="panel-table__cell" data-label="Naam">{{ $signup->full_name }}</td>
                        <td class="panel-table__cell" data-label="Lokaal">{{ $signup->classroom?->number ?? ($signup->is_visitor ? 'Bezoeker' : '-') }}</td>
                        <td class="panel-table__cell" data-label="Leerlingnummer">{{ $signup->student_number }}</td>
                        <td class="panel-table__cell" data-label="Acties">
                            <form method="POST" action="{{ route('panel.competitions.entries.destroy', ['game' => $game->id, 'signup' => $signup->id]) }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="page" value="{{ $players->currentPage() }}">
                                <x-button variant="quiet small" :aria-label="$signup->full_name.' uit '.$game->title.' halen'">Uit de competitie</x-button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </x-panel.table>
        @endif
    @endif
</x-layouts.panel>
