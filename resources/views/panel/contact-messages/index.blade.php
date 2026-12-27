<x-layouts.panel title="Berichten">
    <x-panel.page-header title="Berichten" />

    <x-alert type="success" :message="session('success')" />

    <p class="contact-message-list__intro">
        Berichten van de contactpagina.
        {{ $unread === 0 ? 'Alles is gelezen.' : ($unread === 1 ? '1 bericht is nog ongelezen.' : $unread.' berichten zijn nog ongelezen.') }}
    </p>

    <x-panel.table stack label="Berichten" empty="Er zijn nog geen berichten." empty-icon="inbox" :paginator="$messages" :headers="['Van', 'Bericht', 'Ontvangen', 'Status']">
        @foreach ($messages as $contactMessage)
            <tr @class(['panel-table__row', 'contact-message-list__row--unread' => $contactMessage->read_at === null])>
                <td class="panel-table__cell" data-label="Van">
                    <a class="contact-message-list__from" href="{{ route('panel.messages.show', $contactMessage->id) }}">{{ $contactMessage->name }}</a>
                </td>
                <td class="panel-table__cell" data-label="Bericht">
                    <span class="contact-message-list__excerpt">{{ \Illuminate\Support\Str::limit($contactMessage->message, 80) }}</span>
                </td>
                <td class="panel-table__cell" data-label="Ontvangen">{{ $contactMessage->created_at?->format('d-m-Y H:i') }}</td>
                <td class="panel-table__cell" data-label="Status">
                    @if ($contactMessage->answered_at)
                        <x-panel.badge tone="success">Beantwoord</x-panel.badge>
                    @else
                        <x-panel.badge :tone="$contactMessage->read_at === null ? 'warning' : 'neutral'">{{ $contactMessage->read_at === null ? 'Ongelezen' : 'Gelezen' }}</x-panel.badge>
                    @endif
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
