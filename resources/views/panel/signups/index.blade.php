@php
    // The extra filters start folded on a phone; an active one must stay in sight.
    $filtersActive = collect(['present', 'snack_car_paid', 'visitor', 'classroom_id', 'snack_car', 'confirmation'])
        ->contains(fn ($name) => filled(request()->query($name)));
@endphp
<x-layouts.panel title="Aanmeldingen">
    <x-panel.page-header title="Aanmeldingen">
        <x-button :href="route('panel.signups.create', ['return' => $back])" variant="small"><x-icon name="plus" /> Nieuwe aanmelding</x-button>
    </x-panel.page-header>

    @if ($errors->has('filters'))
        <x-alert type="error" :message="$errors->first('filters')" />
    @endif
    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    @if ($editions->isEmpty())
        <x-alert>Er is nog geen editie aangemaakt.</x-alert>
    @endif

    <form class="signups__filters" method="GET" action="{{ route('panel.signups.index') }}">
        @if ($editions->isNotEmpty())
            <div class="signups__edition">
                <x-panel.filter-select name="event" label="Editie:" :options="$editions" :all="false" :selected="$edition?->getKey()" class="signups__edition-field" />
            </div>
        @endif
        <x-form.field name="search" label="Zoek op naam of email:" variant="small" class="signups__search">
            <x-form.input type="search" variant="small" :value="request()->query('search')" placeholder="Voer naam of email in..." />
        </x-form.field>
        <details class="signups__more" @if ($filtersActive) open @endif>
            <summary class="signups__more-toggle">Filters</summary>
            <div class="signups__more-fields">
                <x-panel.filter-select name="present" label="Aanwezigheid:" :options="['1' => 'Aanwezig', '0' => 'Afwezig']" />
                <x-panel.filter-select name="snack_car_paid" label="Frietkar betaald:" :options="['1' => 'Betaald', '0' => 'Niet betaald']" />
                <x-panel.filter-select name="visitor" label="Bezoeker:" :options="['1' => 'Bezoeker', '0' => 'Geen bezoeker']" />
                <x-panel.filter-select name="classroom_id" label="Klaslokaal:" :options="$classrooms->pluck('number', 'id')" />
                <x-panel.filter-select name="snack_car" label="Frietkar:" :options="['1' => 'Frietkar', '0' => 'Geen frietkar']" />
                <x-panel.filter-select name="confirmation" label="Bevestigingsmail:" :options="['sent' => 'Verstuurd', 'failed' => 'Mislukt', 'none' => 'Niet verstuurd']" />
            </div>
        </details>
        <div class="signups__actions">
            <x-button variant="secondary small">Laat zien</x-button>
            <x-button :href="route('panel.signups.index', array_filter(['event' => $edition?->getKey()]))" variant="quiet small">Filters wissen</x-button>
        </div>
    </form>

    <x-panel.table stack label="Aanmeldingen" empty="Geen aanmeldingen gevonden." empty-icon="users" :paginator="$signups"
        :headers="['Id', 'Naam', ['label' => 'Aanwezig', 'class' => 'panel-table__heading--center'], ['label' => 'Frietkar betaald', 'class' => 'panel-table__heading--center'], 'Klaslokaal', 'Bezoeker', 'Frietkar', 'Studentennummer', 'Acties']">
        @foreach ($signups as $signup)
            {{-- A table row on wide screens, a compact card on a phone (pages/panel-signups.css). --}}
            <tr class="panel-table__row signups__row">
                <td class="panel-table__cell signups__cell signups__cell--id" data-label="Id">{{ $signups->firstItem() + $loop->index }}</td>
                <td class="panel-table__cell signups__cell signups__cell--name" data-label="Naam">
                    <span class="signups__name">{{ $signup->full_name }}</span>
                    <span class="signups__email" title="{{ $signup->email }}">{{ $signup->email }}</span>
                    @if ($signup->confirmation_failed_at)
                        <x-panel.badge tone="warning" class="signups__confirmation">Bevestiging mislukt</x-panel.badge>
                    @endif
                </td>
                <td class="panel-table__cell panel-table__cell--center signups__cell signups__cell--present" data-label="Aanwezig">
                    <x-panel.toggle :url="route('panel.signups.update', $signup->id)" field="is_present" :label="'Aanwezig: '.$signup->full_name" :checked="$signup->is_present" />
                </td>
                <td class="panel-table__cell panel-table__cell--center signups__cell signups__cell--paid" data-label="Frietkar betaald">
                    <x-panel.toggle :url="route('panel.signups.update', $signup->id)" field="has_paid_snack_car" :label="'Betaald frietkar: '.$signup->full_name" :checked="$signup->has_paid_snack_car" />
                </td>
                <td @class(['panel-table__cell', 'signups__cell', 'signups__cell--room', 'signups__cell--empty' => ! $signup->classroom]) data-label="Klaslokaal">
                    @if ($signup->classroom)
                        <x-panel.badge>{{ $signup->classroom->number }}</x-panel.badge>
                    @else
                        -
                    @endif
                </td>
                <td class="panel-table__cell signups__cell signups__cell--visitor" data-label="Bezoeker">
                    <x-panel.badge :tone="$signup->is_visitor ? 'warning' : 'neutral'">
                        <span class="signups__wide">{{ $signup->is_visitor ? 'Ja' : 'Nee' }}</span>
                        <span class="signups__narrow">{{ $signup->is_visitor ? 'Bezoeker' : 'Deelnemer' }}</span>
                    </x-panel.badge>
                </td>
                <td class="panel-table__cell signups__cell signups__cell--snack" data-label="Frietkar">
                    <x-panel.badge :tone="$signup->wants_snack_car ? 'success' : 'neutral'">
                        <span class="signups__wide">{{ $signup->wants_snack_car ? 'Ja' : 'Nee' }}</span>
                        <span class="signups__narrow">{{ $signup->wants_snack_car ? 'Frietkar' : 'Geen frietkar' }}</span>
                    </x-panel.badge>
                </td>
                <td class="panel-table__cell signups__cell signups__cell--number" data-label="Studentennummer"><span class="signups__narrow">Nr. </span>{{ $signup->student_number }}</td>
                <td class="panel-table__cell signups__cell signups__cell--actions" data-label="Acties">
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
