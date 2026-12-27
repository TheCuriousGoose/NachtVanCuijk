@php
    $filtersActive = collect(['present', 'snack_car_paid', 'visitor', 'classroom_id', 'snack_car', 'confirmation'])
        ->contains(fn ($name) => filled(request()->query($name)));
@endphp
<x-layouts.panel title="Inschrijvingen">
    <x-panel.page-header title="Inschrijvingen">
        <x-button :href="route('panel.signups.create', ['return' => $back])" variant="small"><x-icon name="plus" /> Nieuwe inschrijving</x-button>
        <x-button :href="route('panel.check-in.index')" variant="secondary small"><x-icon name="user-check" /> Aan de deur</x-button>
        @if ($event)
            <x-button :href="route('panel.signups.print', ['event' => $event->id])" variant="quiet small"><x-icon name="printer" /> Afdrukken</x-button>
            <x-button :href="route('panel.signups.export', ['event' => $event->id])" variant="quiet small" download><x-icon name="download" /> Exporteren (CSV)</x-button>
        @endif
    </x-panel.page-header>

    @if ($errors->has('filters'))
        <x-alert type="error" :message="$errors->first('filters')" />
    @endif
    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    @if ($events->isEmpty())
        <x-alert>Er is nog geen editie aangemaakt.</x-alert>
    @endif

    <x-panel.other-event-notice :event="$otherEvent" route="panel.signups.index" />

    <form class="signup-list__filters" method="GET" action="{{ route('panel.signups.index') }}">
        @if ($otherEvent)
            <input type="hidden" name="event" value="{{ $otherEvent->id }}">
        @endif
        <div class="signup-list__bar">
            <x-form.field name="search" label="Zoek op naam, e-mail of leerlingnummer" variant="small" class="signup-list__search">
                <x-form.input type="search" variant="small" :value="request()->query('search')" />
            </x-form.field>
            <x-button variant="secondary small">Zoek</x-button>
            @if ($filtersActive || filled(request()->query('search')))
                <x-button :href="route('panel.signups.index', array_filter(['event' => $otherEvent?->id]))" variant="quiet small">Filters wissen</x-button>
            @endif
        </div>
        <details class="signup-list__more" @if ($filtersActive) open @endif>
            <summary class="signup-list__more-toggle">Filters</summary>
            <div class="signup-list__more-fields">
                <x-panel.filter-select name="present" label="Aanwezigheid:" :options="['1' => 'Aanwezig', '0' => 'Afwezig']" />
                <x-panel.filter-select name="snack_car_paid" label="Frietkar betaald:" :options="['1' => 'Betaald', '0' => 'Niet betaald']" />
                <x-panel.filter-select name="visitor" label="Bezoeker:" :options="['1' => 'Bezoeker', '0' => 'Geen bezoeker']" />
                <x-panel.filter-select name="classroom_id" label="Klaslokaal:" :options="$classrooms->pluck('number', 'id')" />
                <x-panel.filter-select name="snack_car" label="Frietkar:" :options="['1' => 'Frietkar', '0' => 'Geen frietkar']" />
                <x-panel.filter-select name="confirmation" label="Bevestigingsmail:" :options="['sent' => 'Verstuurd', 'failed' => 'Mislukt', 'none' => 'Niet verstuurd']" />
                <x-button variant="secondary small">Pas filters toe</x-button>
            </div>
        </details>
    </form>

    <x-panel.table stack="wide" label="Inschrijvingen" empty="Geen inschrijvingen gevonden." empty-icon="users" :paginator="$signups" :noun="['inschrijving', 'inschrijvingen']"
        :headers="['Naam', ['label' => 'Aanwezig', 'class' => 'panel-table__heading--center'], ['label' => 'Frietkar betaald', 'class' => 'panel-table__heading--center'], 'Klaslokaal', 'Bezoeker', 'Frietkar', 'Leerlingnummer', 'Acties']">
        @foreach ($signups as $signup)
            <tr class="panel-table__row signup-list__row">
                <td class="panel-table__cell signup-list__cell signup-list__cell--name" data-label="Naam">
                    <span class="signup-list__name">{{ $signup->full_name }}</span>
                    <span class="signup-list__email" title="{{ $signup->email }}">{{ $signup->email }}</span>
                    @if ($signup->confirmation_failed_at)
                        <x-panel.badge tone="warning" class="signup-list__confirmation">Bevestiging mislukt</x-panel.badge>
                    @endif
                </td>
                <td class="panel-table__cell panel-table__cell--center signup-list__cell signup-list__cell--present" data-label="Aanwezig">
                    <x-panel.toggle :url="route('panel.signups.update', $signup->id)" field="is_present" :label="'Aanwezig: '.$signup->full_name" :checked="$signup->is_present" />
                </td>
                <td class="panel-table__cell panel-table__cell--center signup-list__cell signup-list__cell--paid" data-label="Frietkar betaald">
                    <x-panel.toggle :url="route('panel.signups.update', $signup->id)" field="has_paid_snack_car" :label="'Betaald frietkar: '.$signup->full_name" :checked="$signup->has_paid_snack_car" />
                </td>
                <td @class(['panel-table__cell', 'signup-list__cell', 'signup-list__cell--room', 'signup-list__cell--empty' => ! $signup->classroom]) data-label="Klaslokaal">
                    @if ($signup->classroom)
                        <x-panel.badge>{{ $signup->classroom->number }}</x-panel.badge>
                    @else
                        -
                    @endif
                </td>
                <td class="panel-table__cell signup-list__cell signup-list__cell--visitor" data-label="Bezoeker">
                    <x-panel.badge :tone="$signup->is_visitor ? 'warning' : 'neutral'">
                        <span class="signup-list__wide">{{ $signup->is_visitor ? 'Ja' : 'Nee' }}</span>
                        <span class="signup-list__narrow">{{ $signup->is_visitor ? 'Bezoeker' : 'Deelnemer' }}</span>
                    </x-panel.badge>
                </td>
                <td class="panel-table__cell signup-list__cell signup-list__cell--snack" data-label="Frietkar">
                    <x-panel.badge :tone="$signup->wants_snack_car ? 'success' : 'neutral'">
                        <span class="signup-list__wide">{{ $signup->wants_snack_car ? 'Ja' : 'Nee' }}</span>
                        <span class="signup-list__narrow">{{ $signup->wants_snack_car ? 'Frietkar' : 'Geen frietkar' }}</span>
                    </x-panel.badge>
                </td>
                <td class="panel-table__cell signup-list__cell signup-list__cell--number" data-label="Leerlingnummer"><span class="signup-list__narrow">Nr. </span>{{ $signup->student_number }}</td>
                <td class="panel-table__cell signup-list__cell signup-list__cell--actions" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.signups.edit', ['signup' => $signup->id, 'return' => $back])" variant="quiet small">Bewerken</x-button>
                        @if ($signup->confirmation_failed_at)
                            <form method="POST" action="{{ route('panel.signups.confirmation', $signup->id) }}">
                                @csrf
                                <x-button variant="quiet small" :aria-label="'Bevestiging opnieuw versturen aan '.$signup->full_name">Opnieuw versturen</x-button>
                            </form>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
