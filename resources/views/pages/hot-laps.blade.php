<x-layouts.public title="F1 Hotlaps" bare>
    <div class="hot-laps">
        <div class="hot-laps__entry">
            <h1 class="hot-laps__title">F1 hotlap invoeren</h1>

            <x-alert type="success" :message="session('success')" />
            <x-alert type="error" :message="session('error')" />

            @if ($event)
                <form class="hot-laps__form" method="POST" action="{{ route('hot-laps.store') }}">
                    @csrf
                    <x-form.field name="name" label="Voornaam en achternaam" class="hot-laps__field">
                        <x-form.input maxlength="255" placeholder="bijv. Alex Cooper" required />
                    </x-form.field>
                    <x-form.field name="time" label="Rondetijd (m:ss:ms)" class="hot-laps__field">
                        <x-form.input placeholder="bijv. 1:16:330" required />
                    </x-form.field>
                    <x-button variant="large">Opslaan</x-button>
                </form>
            @else
                <x-alert>Rondetijden invoeren kan zodra de datum bekend is.</x-alert>
            @endif
        </div>

        <div class="hot-laps__ranking">
            <h2 class="hot-laps__title">F1 Rondetijden</h2>
            <div class="hot-laps__scroll">
                <table class="hot-laps__table">
                    <thead>
                    <tr>
                        <th class="hot-laps__heading" scope="col">Positie</th>
                        <th class="hot-laps__heading" scope="col">Naam en achternaam</th>
                        <th class="hot-laps__heading hot-laps__heading--number" scope="col">Rondetijd</th>
                        <th class="hot-laps__heading hot-laps__heading--number" scope="col">Verschil</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($hotLaps as $hotLap)
                        <tr @class(['hot-laps__row', 'hot-laps__row--fastest' => $loop->first])>
                            <td class="hot-laps__cell hot-laps__cell--position">{{ $loop->iteration }}</td>
                            <td class="hot-laps__cell">{{ $hotLap->name }}</td>
                            <td class="hot-laps__cell hot-laps__cell--number hot-laps__cell--time">{{ $hotLap->formatted_time }}</td>
                            {{-- Behind the fastest lap; the leader has no gap. --}}
                            <td class="hot-laps__cell hot-laps__cell--number hot-laps__cell--gap">{{ $loop->first ? '' : '+'.number_format(($hotLap->lap_time_ms - $hotLaps->first()->lap_time_ms) / 1000, 3, '.', '') }}</td>
                        </tr>
                    @empty
                        <tr class="hot-laps__row">
                            <td class="hot-laps__cell" colspan="4">Nog geen rondetijden.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.public>
