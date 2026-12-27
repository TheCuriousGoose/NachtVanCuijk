<x-layouts.panel title="Mailings">
    <x-panel.page-header title="Mailings">
        <x-button :href="route('panel.mailings.create')" variant="small"><x-icon name="plus" /> Nieuwe mailing</x-button>
        <x-button :href="route('panel.opt-outs.index')" variant="secondary small"><x-icon name="mail-x" /> Uitschrijvingen ({{ $optOuts }})</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />
    <x-panel.mail-warnings />

    <x-panel.table stack label="Mailings" empty="Nog geen mailings." empty-icon="mail" :paginator="$mailings" :headers="['Onderwerp', 'Doelgroep', 'Status', 'Verstuurd', 'Acties']">
        @foreach ($mailings as $mailing)
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Onderwerp">{{ $mailing->subject }}</td>
                <td class="panel-table__cell" data-label="Doelgroep">{{ $mailing->audience->label() }}</td>
                <td class="panel-table__cell" data-label="Status">
                    <x-panel.badge :tone="match ($mailing->status->value) { 'sent' => 'success', 'sending', 'paused' => 'warning', default => 'neutral' }">{{ $mailing->status->label() }}</x-panel.badge>
                </td>
                <td class="panel-table__cell" data-label="Verstuurd">
                    @if ($mailing->isDraft())
                        -
                    @else
                        {{ (int) $mailing->sent_count }} van {{ (int) $mailing->recipients_count }}
                        @if ((int) $mailing->failed_count > 0)
                            ({{ (int) $mailing->failed_count }} mislukt)
                        @endif
                    @endif
                </td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.mailings.show', $mailing->id)" variant="quiet small" :aria-label="'Openen: '.$mailing->subject">Openen</x-button>
                        @if ($mailing->isDraft())
                            <x-button :href="route('panel.mailings.edit', $mailing->id)" variant="quiet small" :aria-label="'Bewerken: '.$mailing->subject">Bewerken</x-button>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
