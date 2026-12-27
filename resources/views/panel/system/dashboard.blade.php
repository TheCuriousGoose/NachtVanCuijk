@php
    $count = fn (int $number, string $one, string $many) => number_format($number, 0, ',', '.').' '.($number === 1 ? $one : $many);
    $number = fn (int $value) => number_format($value, 0, ',', '.');
    $percentage = fn (int $part, int $whole) => $whole > 0 ? (int) round($part / $whole * 100) : 0;
@endphp
<x-layouts.panel title="Dashboard">
    <x-panel.page-header title="Dashboard">
        @if ($edition)
            <x-button :href="route('panel.signups.create', ['return' => ['event' => $edition->id]])" variant="small"><x-icon name="plus" /> Nieuwe inschrijving</x-button>
            <x-button :href="route('panel.check-in.index')" variant="secondary small"><x-icon name="user-check" /> Aan de deur</x-button>
        @else
            <x-button :href="route('panel.events.create')" variant="small"><x-icon name="plus" /> Nieuwe editie</x-button>
        @endif
    </x-panel.page-header>

    <p class="dashboard__intro">
        Welkom, {{ $username }}.
        @if ($edition)
            Dit is {{ $edition->select_label }}, aanvang {{ $edition->formatted_time }}.
        @endif
    </p>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    @if ($attention === [])
        <p class="dashboard__calm"><x-icon name="circle-check" /> Er is nu niets dat aandacht vraagt.</p>
    @else
        <ul class="dashboard__attention" aria-label="Aandachtspunten">
            @foreach ($attention as $item)
                <li class="dashboard__notice">
                    <span><x-icon name="triangle-alert" class="dashboard__warning" /> <strong>Let op:</strong> {{ $item['text'] }}</span>
                    <a href="{{ $item['url'] }}">{{ $item['link'] }}</a>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($edition)
        @php
            $capacity = (int) $classrooms->sum('capacity');
            $free = (int) $classrooms->sum(fn ($classroom) => max(0, $classroom->capacity - $classroom->signups_count));
            $unpaid = $totals['snack_ordered'] - $totals['snack_paid'];
            $participants = $totals['total'] - $totals['visitors'];
        @endphp

        <div class="dashboard__stats">
            <x-panel.stat label="Inschrijvingen" icon="users" :value="$number($totals['total'])" hero>
                <span>{{ $count($participants, 'deelnemer', 'deelnemers') }}, {{ $count($totals['visitors'], 'bezoeker', 'bezoekers') }}</span>
                @if (is_string($comparison))
                    <span>{{ $comparison }}</span>
                @elseif ($comparison)
                    <span>
                        @if ($comparison['difference'] === 0)
                            Evenveel als de vorige editie
                        @else
                            {{ $number(abs($comparison['difference'])) }} {{ $comparison['difference'] > 0 ? 'meer' : 'minder' }} dan de vorige editie
                        @endif
                        {{ $comparison['days'] > 0 ? $count($comparison['days'], 'dag', 'dagen').' voor de start' : 'in totaal' }}.
                    </span>
                @endif
            </x-panel.stat>

            <x-panel.stat label="Vrije plekken" icon="armchair" :value="$number($free)">
                <span>van {{ $count($capacity, 'plek', 'plekken') }} in {{ $count($classrooms->count(), 'lokaal', 'lokalen') }}</span>
                <x-panel.meter :value="$capacity - $free" :max="$capacity" />
                <span>{{ $percentage($capacity - $free, $capacity) }}% bezet</span>
            </x-panel.stat>

            <x-panel.stat label="Aanwezig" icon="user-check" :value="$number($totals['present'])">
                <x-panel.meter :value="$totals['present']" :max="$totals['total']" />
                <span>{{ $percentage($totals['present'], $totals['total']) }}% van de inschrijvingen is binnen</span>
            </x-panel.stat>

            <x-panel.stat label="Frietkar nog te ontvangen" icon="utensils" :value="'€ '.number_format($unpaid * (float) $edition->snack_car_price, 2, ',', '.')">
                <span>{{ $number($totals['snack_ordered']) }} besteld, {{ $number($totals['snack_paid']) }} betaald</span>
                <x-panel.meter :value="$totals['snack_paid']" :max="$totals['snack_ordered']" />
            </x-panel.stat>
        </div>

        <div class="dashboard__grid">
            <section class="dashboard__card dashboard__card--wide" aria-labelledby="dashboard-days">
                <h2 class="dashboard__heading" id="dashboard-days"><x-icon name="chart-column" class="dashboard__icon" /> Inschrijvingen per dag</h2>
                @if ($days['points'] === [])
                    <p class="dashboard__empty">Nog geen inschrijvingen.</p>
                @else
                    @php
                        $points = collect($days['points']);
                        $peak = $points->sortByDesc('value')->first();
                        $summary = $count($points->sum('value'), 'inschrijving', 'inschrijvingen')
                            .($points->count() === 1 ? ' op '.$peak['label'] : ' van '.$points->first()['label'].' tot en met '.$points->last()['label'])
                            .($points->count() > 1 && $points->sum('value') > 0 ? ', de drukste dag was '.$peak['label'].' met '.$number($peak['value']) : '')
                            .($days['earlier'] > 0 ? '. Daarvoor: '.$number($days['earlier']) : '')
                            .'.';
                    @endphp
                    <x-panel.columns :points="$days['points']" :summary="$summary" value-heading="Inschrijvingen" />
                @endif
            </section>

            <section class="dashboard__card" aria-labelledby="dashboard-classrooms">
                <h2 class="dashboard__heading" id="dashboard-classrooms"><x-icon name="door-open" class="dashboard__icon" /> Bezetting per lokaal</h2>
                @if ($classrooms->isEmpty())
                    <p class="dashboard__empty">Nog geen klaslokalen.</p>
                @else
                    <x-panel.bars :rows="$classrooms->map(fn ($classroom) => [
                        'label' => $classroom->number,
                        'value' => $classroom->signups_count,
                        'max' => $classroom->capacity,
                        'figure' => $classroom->signups_count.' / '.$classroom->capacity
                            .($classroom->signups_count > $classroom->capacity ? ' te vol' : ($classroom->isFull() && $classroom->capacity > 0 ? ' vol' : '')),
                        'tone' => $classroom->isFull() && ($classroom->capacity > 0 || $classroom->signups_count > 0) ? 'warning' : null,
                    ])" />
                @endif
            </section>

            <section class="dashboard__card" aria-labelledby="dashboard-games">
                <h2 class="dashboard__heading" id="dashboard-games"><x-icon name="trophy" class="dashboard__icon" /> Competitie-inschrijvingen per game</h2>
                @if ($games->isEmpty())
                    <p class="dashboard__empty">Deze editie heeft nog geen games.</p>
                @else
                    @php($most = max(1, (int) $games->max('entries_count')))
                    <x-panel.bars :rows="$games->map(fn ($game) => [
                        'label' => $game->title,
                        'value' => (int) $game->entries_count,
                        'max' => $most,
                        'figure' => $number((int) $game->entries_count),
                    ])" />
                @endif
            </section>

            <section class="dashboard__card dashboard__card--wide" aria-labelledby="dashboard-latest">
                <h2 class="dashboard__heading" id="dashboard-latest"><x-icon name="users" class="dashboard__icon" /> Laatste inschrijvingen</h2>
                @if ($latest->isEmpty())
                    <p class="dashboard__empty">Nog geen inschrijvingen.</p>
                @else
                    <ul class="dashboard__latest">
                        @foreach ($latest as $signup)
                            <li class="dashboard__person">
                                <a class="dashboard__name" href="{{ route('panel.signups.edit', ['signup' => $signup->id, 'return' => ['event' => $edition->id]]) }}">{{ $signup->full_name }}</a>
                                <span class="dashboard__meta">
                                    {{ $signup->is_visitor ? 'Bezoeker' : ($signup->classroom?->number ?? 'Geen lokaal') }}
                                    @if ($signup->created_at)
                                        &middot; {{ $signup->created_at->translatedFormat('j M H:i') }}
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <a href="{{ route('panel.signups.index') }}">Alle inschrijvingen</a>
                @endif
            </section>
        </div>
    @endif
</x-layouts.panel>
