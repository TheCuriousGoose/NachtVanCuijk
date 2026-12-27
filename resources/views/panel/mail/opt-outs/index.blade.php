<x-layouts.panel title="Uitschrijvingen">
    <x-panel.page-header title="Uitschrijvingen">
        <x-button :href="route('panel.mailings.index')" variant="quiet small"><x-icon name="arrow-left" /> Alle mailings</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />

    <p>{{ $total }} {{ $total === 1 ? 'adres krijgt' : 'adressen krijgen' }} geen mailings. Bevestigingen van inschrijvingen komen wel aan.</p>

    <form class="panel-toolbar" method="POST" action="{{ route('panel.opt-outs.store') }}">
        @csrf
        <x-form.field name="email" label="Adres uitschrijven" required class="mailing__test">
            <x-form.input type="email" autocomplete="off" />
        </x-form.field>
        <x-button variant="secondary"><x-icon name="plus" /> Toevoegen</x-button>
    </form>

    <form class="panel-toolbar" method="GET" action="{{ route('panel.opt-outs.index') }}" role="search">
        <x-form.field name="search" label="Zoek op e-mailadres" class="mailing__test">
            <input type="search" class="form-input" id="search" name="search" value="{{ $search }}" maxlength="100">
        </x-form.field>
        <div class="panel-toolbar__actions">
            <x-button variant="secondary">Zoeken</x-button>
            @if ($search !== '')
                <x-button :href="route('panel.opt-outs.index')" variant="quiet">Wissen</x-button>
            @endif
        </div>
    </form>

    <x-panel.table stack label="Uitgeschreven adressen" empty="Geen adressen gevonden." empty-icon="mail-x" :paginator="$optOuts" :headers="['E-mail', 'Sinds', 'Acties']">
        @foreach ($optOuts as $optOut)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="E-mail">{{ $optOut->email }}</td>
                <td class="panel-table__cell" data-label="Sinds">{{ $optOut->created_at?->format('d-m-Y') }}</td>
                <td class="panel-table__cell" data-label="Acties">
                    <x-panel.confirm :id="'remove-opt-out-'.$optOut->id" :action="route('panel.opt-outs.destroy', $optOut->id)" method="DELETE" title="Van de lijst halen?" label="Verwijderen" danger>
                        <p>{{ $optOut->email }} kan daarna weer mailings krijgen. Doe dit alleen als deze persoon er zelf om vraagt. Toestemming voor nieuws komt niet vanzelf terug.</p>
                    </x-panel.confirm>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
