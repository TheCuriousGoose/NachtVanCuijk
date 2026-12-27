<x-layouts.panel :title="$mailing->subject">
    <x-panel.page-header :title="$mailing->subject">
        @if ($mailing->isDraft())
            <x-button :href="route('panel.mailings.confirm', $mailing->id)" variant="small"><x-icon name="send" /> Controleren en versturen</x-button>
            <x-button :href="route('panel.mailings.edit', $mailing->id)" variant="secondary small"><x-icon name="pencil" /> Bewerken</x-button>
        @endif
        <form method="POST" action="{{ route('panel.mailings.duplicate', $mailing->id) }}">
            @csrf
            <x-button variant="quiet small"><x-icon name="copy" /> Dupliceren</x-button>
        </form>
        <x-button :href="route('panel.mailings.index')" variant="quiet small"><x-icon name="arrow-left" /> Alle mailings</x-button>
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />
    @if (! $mailing->isDraft() || $errors->isEmpty())
        <x-panel.mail-warnings />
    @endif

    <p class="mailing__audience">
        <x-panel.badge>{{ $mailing->status->label() }}</x-panel.badge>
        {{ $audience }}. Uitgeschreven adressen krijgen niets.
    </p>

    @if ($mailing->isDraft())
        <p class="mailing__count"><strong>{{ $count }}</strong> {{ $count === 1 ? 'ontvanger' : 'ontvangers' }} als je nu verstuurt.</p>

        <form class="panel-toolbar" method="POST" action="{{ route('panel.mailings.test', $mailing->id) }}">
            @csrf
            <x-form.field name="email" label="Stuur een test naar" required class="mailing__test">
                <x-form.input type="email" autocomplete="email" />
            </x-form.field>
            <x-button variant="secondary"><x-icon name="send" /> Test versturen</x-button>
        </form>
    @else
        <section class="mailing__progress" aria-labelledby="mailing-progress">
            <h2 class="mailing__heading mailing__heading--flush" id="mailing-progress">Voortgang</h2>
            @php($done = $counts['total'] - $counts['pending'])
            <p class="mailing__figure">{{ $counts['sent'] }} van {{ $counts['total'] }} verstuurd</p>
            <x-panel.meter :value="$done" :max="$counts['total']" />
            <p class="mailing__numbers">
                {{ $counts['pending'] }} in de wachtrij, {{ $counts['failed'] }} mislukt, {{ $counts['skipped'] }} overgeslagen
                @if ($mailing->finished_at)
                    &middot; klaar op {{ $mailing->finished_at->format('d-m-Y H:i') }}
                @elseif ($mailing->started_at)
                    &middot; gestart op {{ $mailing->started_at->format('d-m-Y H:i') }}
                @endif
            </p>
            <div class="panel-actions">
                @if ($mailing->status->value === 'sending')
                    <form method="POST" action="{{ route('panel.mailings.pause', $mailing->id) }}">
                        @csrf
                        <x-button variant="secondary small"><x-icon name="pause" /> Pauzeren</x-button>
                    </form>
                    <x-button :href="route('panel.mailings.show', $mailing->id)" variant="quiet small"><x-icon name="refresh-cw" /> Ververs</x-button>
                @elseif ($mailing->status->value === 'paused')
                    <form method="POST" action="{{ route('panel.mailings.resume', $mailing->id) }}">
                        @csrf
                        <x-button variant="small"><x-icon name="play" /> Hervatten</x-button>
                    </form>
                @endif
                @if ($counts['failed'] > 0)
                    <form method="POST" action="{{ route('panel.mailings.retry', $mailing->id) }}">
                        @csrf
                        <x-button variant="secondary small"><x-icon name="rotate-ccw" /> Mislukte opnieuw proberen</x-button>
                    </form>
                @endif
            </div>
        </section>

        @if ($failed->total() > 0)
            <h2 class="mailing__heading">Mislukt</h2>
            <x-panel.table stack label="Mislukte mails" :paginator="$failed" :headers="['E-mail', 'Reden']">
                @foreach ($failed as $recipient)
                    <tr class="panel-table__row">
                        <td class="panel-table__cell" data-label="E-mail">{{ $recipient->email }}</td>
                        <td class="panel-table__cell" data-label="Reden">{{ $recipient->error }}</td>
                    </tr>
                @endforeach
            </x-panel.table>
        @endif
    @endif

    <h2 class="mailing__heading">Voorbeeld</h2>
    <p class="mailing__note">Zo komt de mail eruit, met "Voornaam" als voorbeeld. De datum en tijd zijn die van de actieve editie.</p>
    {{-- The sandbox runs no scripts and keeps the mail away from the panel. --}}
    <iframe class="mailing__preview" title="Voorbeeld van de mail" sandbox="" srcdoc="{{ $preview }}"></iframe>

    @if ($mailing->isDraft())
        <div class="mailing__remove">
            <x-panel.confirm :id="'delete-mailing-'.$mailing->id" :action="route('panel.mailings.destroy', $mailing->id)" method="DELETE" title="Concept verwijderen?" label="Concept verwijderen" confirm="Verwijderen" icon="trash-2" trigger="danger small" danger>
                <p>"{{ $mailing->subject }}" wordt verwijderd.</p>
            </x-panel.confirm>
        </div>
    @endif
</x-layouts.panel>
