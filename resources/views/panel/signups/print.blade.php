<x-layouts.panel title="Inschrijvingen afdrukken">
    <x-panel.page-header title="Lijst om af te drukken">
        <x-button type="button" variant="small" data-print hidden><x-icon name="printer" /> Afdrukken</x-button>
        <x-button :href="route('panel.signups.index', array_filter(['event' => $event?->id]))" variant="quiet small"><x-icon name="arrow-left" /> Terug</x-button>
    </x-panel.page-header>

    <nav class="signup-print__sort" aria-label="Volgorde">
        <span class="signup-print__sort-label">Volgorde:</span>
        <a class="signup-print__sort-link" href="{{ route('panel.signups.print', array_filter(['event' => $event?->id])) }}" @if (! $byRoom) aria-current="true" @endif>Op naam</a>
        <a class="signup-print__sort-link" href="{{ route('panel.signups.print', array_filter(['event' => $event?->id, 'sort' => 'room'])) }}" @if ($byRoom) aria-current="true" @endif>Op lokaal</a>
    </nav>

    <p class="signup-print__event">{{ $event?->select_label ?? 'Geen editie' }} &middot; {{ $total }} {{ $total === 1 ? 'inschrijving' : 'inschrijvingen' }} &middot; afgedrukt op {{ now()->format('d-m-Y H:i') }}</p>

    @if ($total === 0)
        <p>Er zijn nog geen inschrijvingen.</p>
    @else
        <div class="signup-print__scroll" role="region" aria-label="Lijst" tabindex="0">
            <table class="signup-print__table">
                <thead class="signup-print__head">
                    <tr>
                        <th class="signup-print__heading signup-print__heading--box" scope="col">Binnen</th>
                        <th class="signup-print__heading" scope="col">Naam</th>
                        <th class="signup-print__heading" scope="col">Lokaal</th>
                        <th class="signup-print__heading signup-print__heading--number" scope="col">Leerlingnr.</th>
                        <th class="signup-print__heading signup-print__heading--box" scope="col">Frietkar betaald</th>
                    </tr>
                </thead>
                @foreach ($groups as $room => $signups)
                    <tbody>
                        @if ($byRoom)
                            <tr>
                                <th class="signup-print__group" scope="colgroup" colspan="5">{{ $room }} ({{ $signups->count() }})</th>
                            </tr>
                        @endif
                        @foreach ($signups as $signup)
                            <tr class="signup-print__row">
                                <td class="signup-print__cell signup-print__cell--box">
                                    <span class="signup-print__box" role="img" aria-label="{{ $signup->is_present ? 'Al binnen' : 'Nog niet binnen' }}">{{ $signup->is_present ? '✓' : '' }}</span>
                                </td>
                                <td class="signup-print__cell">{{ $signup->full_name }}</td>
                                <td class="signup-print__cell">{{ $signup->classroom?->number ?? ($signup->is_visitor ? 'Bezoeker' : '-') }}</td>
                                <td class="signup-print__cell signup-print__cell--number">{{ $signup->student_number }}</td>
                                <td class="signup-print__cell signup-print__cell--box">
                                    @if ($signup->wants_snack_car || $signup->has_paid_snack_car)
                                        <span class="signup-print__box" role="img" aria-label="{{ $signup->has_paid_snack_car ? 'Betaald' : 'Nog niet betaald' }}">{{ $signup->has_paid_snack_car ? '✓' : '' }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
        </div>
    @endif
</x-layouts.panel>
