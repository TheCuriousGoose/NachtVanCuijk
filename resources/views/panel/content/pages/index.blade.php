<x-layouts.panel title="Pagina's">
    <x-panel.page-header title="Pagina's">
        <x-button :href="route('panel.pages.create', $event)" variant="small">Nieuwe pagina</x-button>
    </x-panel.page-header>

    <p class="page-list__event">
        <strong>{{ $event->select_label }}</strong>.
        {{ $event->is_active ? 'Dit is de actieve editie: wat je op de website zet staat er meteen.' : 'Deze editie staat niet op de website. Pas rustig aan en bekijk het voorbeeld.' }}
    </p>

    @if ($chosen !== null)
        <form class="page-list__elsewhere" method="POST" action="{{ route('panel.event-selection.update') }}">
            @csrf
            <input type="hidden" name="event" value="{{ $event->id }}">
            <input type="hidden" name="from" value="panel.pages.index">
            <span>Je werkt verder in {{ $chosen->select_label }}.</span>
            <x-button variant="quiet small">Overschakelen naar deze editie</x-button>
        </form>
    @endif

    <x-alert type="success" :message="session('success')" />
    <x-alert type="warning" :message="session('warning')" />
    <x-alert type="error" :message="session('error')" />

    <x-panel.tabs label="Welke pagina's" :tabs="collect(\App\Services\Content\PageListQuery::FILTERS)->mapWithKeys(fn (string $text, string $value) => [
        $text.' ('.$counts[$value].')' => [route('panel.pages.index', [$event] + ($value === 'all' ? [] : ['filter' => $value])), $filter === $value],
    ])->all()" />

    @if ($filter === 'trash')
        <x-panel.pages.trash :event="$event" :pages="$trashed" />
    @else
        @if ($searchable)
            <form class="panel-toolbar" method="GET" action="{{ route('panel.pages.index', $event) }}" role="search">
                @if ($filter !== 'all')
                    <input type="hidden" name="filter" value="{{ $filter }}">
                @endif
                <x-form.field name="q" label="Zoek een pagina">
                    <x-form.input type="search" :value="$search" maxlength="100" />
                </x-form.field>
                <div class="panel-toolbar__actions">
                    <x-button variant="secondary">Zoeken</x-button>
                </div>
            </form>
        @endif

        <x-panel.table stack label="Pagina's" :headers="['Pagina', 'Status', 'In menu', 'Laatst aangepast']" :empty="$search === '' ? 'Hier staat nu niets.' : 'Geen pagina gevonden.'">
            @foreach ($rows as $row)
                <x-panel.pages.row :event="$event" :row="$row" />
            @endforeach
        </x-panel.table>
    @endif
</x-layouts.panel>
