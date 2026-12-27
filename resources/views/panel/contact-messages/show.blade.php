<x-layouts.panel title="Bericht">
    <x-panel.page-header title="Bericht">
        <x-button :href="route('panel.messages.index')" variant="quiet small"><x-icon name="arrow-left" /> Alle berichten</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />

    <article class="contact-message">
        <dl class="contact-message__meta">
            <dt class="contact-message__term">Van</dt>
            <dd class="contact-message__value">{{ $contactMessage->name }}</dd>
            <dt class="contact-message__term">E-mailadres</dt>
            <dd class="contact-message__value">{{ $contactMessage->email }}</dd>
            <dt class="contact-message__term">Ontvangen</dt>
            <dd class="contact-message__value">{{ $contactMessage->created_at?->translatedFormat('j F Y, H:i') }}</dd>
            @if ($contactMessage->answered_at)
                <dt class="contact-message__term">Beantwoord</dt>
                <dd class="contact-message__value">{{ $contactMessage->answered_at->translatedFormat('j F Y, H:i') }}</dd>
            @endif
            @if ($contactMessage->event)
                <dt class="contact-message__term">Editie</dt>
                <dd class="contact-message__value">{{ $contactMessage->event->select_label }}</dd>
            @endif
        </dl>

        <p class="contact-message__body">{{ $contactMessage->message }}</p>

        <div class="contact-message__actions">
            {{-- Encoded: an address may contain ? or &, which would add fields to the new mail. --}}
            <x-button :href="'mailto:'.str_replace('%40', '@', rawurlencode($contactMessage->email)).'?subject='.rawurlencode('Re: je bericht aan de '.$site->organisationName())" variant="small"><x-icon name="reply" /> Beantwoorden</x-button>
            <form method="POST" action="{{ route('panel.messages.answered', $contactMessage->id) }}">
                @csrf
                <input type="hidden" name="answered" value="{{ $contactMessage->answered_at ? 0 : 1 }}">
                <x-button variant="secondary small">@if ($contactMessage->answered_at)Toch niet beantwoord @else<x-icon name="check" /> Markeer als beantwoord @endif</x-button>
            </form>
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
