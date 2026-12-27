<x-layouts.panel title="Bericht">
    <x-panel.page-header title="Bericht">
        <x-button :href="route('panel.messages.index')" variant="quiet small"><x-icon name="arrow-left" /> Alle berichten</x-button>
    </x-panel.page-header>

    <article class="message">
        <dl class="message__meta">
            <dt class="message__term">Van</dt>
            <dd class="message__value">{{ $contactMessage->name }}</dd>
            <dt class="message__term">E-mailadres</dt>
            <dd class="message__value">{{ $contactMessage->email }}</dd>
            <dt class="message__term">Ontvangen</dt>
            <dd class="message__value">{{ $contactMessage->created_at?->translatedFormat('j F Y, H:i') }}</dd>
            @if ($contactMessage->event)
                <dt class="message__term">Editie</dt>
                <dd class="message__value">{{ $contactMessage->event->select_label }}</dd>
            @endif
        </dl>

        {{-- The line breaks of the sender are kept by the style, so nothing needs to be unescaped. --}}
        <p class="message__body">{{ $contactMessage->message }}</p>

        <div class="message__actions">
            {{-- Encoded: an address may contain ? or &, which would add fields to the new mail. --}}
            <x-button :href="'mailto:'.str_replace('%40', '@', rawurlencode($contactMessage->email)).'?subject='.rawurlencode('Re: je bericht aan de '.app(\App\Services\Settings\SiteSettings::class)->organisationName())" variant="small"><x-icon name="reply" /> Beantwoorden</x-button>
            <form method="POST" action="{{ route('panel.messages.unread', $contactMessage->id) }}">
                @csrf
                <x-button variant="secondary small"><x-icon name="inbox" /> Markeer als ongelezen</x-button>
            </form>
            <x-panel.confirm :id="'delete-message-'.$contactMessage->id" :action="route('panel.messages.destroy', $contactMessage->id)" method="DELETE" title="Bericht verwijderen?" label="Verwijderen" icon="trash-2" danger>
                <p>Het bericht van {{ $contactMessage->name }} wordt voorgoed verwijderd.</p>
            </x-panel.confirm>
        </div>
    </article>
</x-layouts.panel>
