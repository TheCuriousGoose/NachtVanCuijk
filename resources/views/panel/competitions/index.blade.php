<x-layouts.panel title="Competitie">
    <x-panel.page-header title="Competitie aanmeldingen" />

    @if ($errors->has('filters'))
        <x-alert type="error" :message="$errors->first('filters')" />
    @endif

    @if ($editions->isEmpty())
        <x-alert>Er is nog geen editie aangemaakt.</x-alert>
    @endif

    <form class="competitions__filters" method="GET" action="{{ route('panel.competitions.index') }}">
        @if ($editions->isNotEmpty())
            <x-panel.filter-select name="event" label="Editie:" :options="$editions" :all="false" :selected="$edition?->getKey()" />
        @endif
        <div class="competitions__actions">
            <x-button variant="secondary small">Laat zien</x-button>
        </div>
    </form>

    <x-panel.table stack label="Competitie aanmeldingen" empty="Nog geen aanmeldingen voor de competities." empty-icon="trophy"
        :headers="['Id', 'Voornaam', 'Achternaam', 'Email', 'Klaslokaal', ...$games->pluck('title')]">
        @foreach ($entries as $signup)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Id">{{ $loop->iteration }}</td>
                <td class="panel-table__cell" data-label="Voornaam">{{ $signup->first_name }}</td>
                <td class="panel-table__cell" data-label="Achternaam">{{ $signup->last_name }}</td>
                <td class="panel-table__cell" data-label="Email">{{ $signup->email }}</td>
                <td class="panel-table__cell" data-label="Klaslokaal">{{ $signup->classroom?->number ?? '-' }}</td>
                @foreach ($games as $game)
                    <td class="panel-table__cell" data-label="{{ $game->title }}">
                        @if ($signup->competitionGames->contains('id', $game->id))
                            <x-panel.badge tone="success">Ja</x-panel.badge>
                        @else
                            <x-panel.badge>Nee</x-panel.badge>
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
