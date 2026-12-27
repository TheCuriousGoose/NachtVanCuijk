@php
    use App\Enums\BlockPage;
@endphp
<x-layouts.panel title="Pagina's">
    <x-panel.page-header title="Pagina's">
        <x-button :href="route('panel.events.index')" variant="quiet small">Andere editie</x-button>
    </x-panel.page-header>

    <p class="pages__edition">
        <strong>{{ $event->select_label }}</strong>.
        {{ $event->is_active ? 'Dit is de actieve editie: wat je bijwerkt staat meteen op de website.' : 'Deze editie staat niet op de website. Pas rustig aan en bekijk het voorbeeld.' }}
    </p>

    <x-alert type="success" :message="session('success')" />
    <x-alert type="error" :message="session('error')" />

    <x-panel.table stack label="Pagina's" :headers="['Pagina', 'Status', 'Acties']">
        @foreach ($pages as $page)
            @php
                $path = route($page->route(), absolute: false);
                // The confirmation only follows a signup, so there is nothing to visit.
                $live = $event->is_active && $page !== BlockPage::Confirmation;
            @endphp
            <tr class="panel-table__row">
                <td class="panel-table__cell" data-label="Pagina">
                    <div class="pages__page">
                        <a class="pages__title" href="{{ route('panel.editor.show', [$event, $page->value]) }}">{{ $page->label() }}</a>
                        <span class="pages__address">{{ $path }}</span>
                    </div>
                </td>
                <td class="panel-table__cell" data-label="Status">
                    @if (in_array($page, $drafts, true))
                        <x-panel.badge tone="warning">Niet-gepubliceerde wijzigingen</x-panel.badge>
                    @elseif ($event->is_active)
                        <x-panel.badge tone="success">Op de website</x-panel.badge>
                    @else
                        <x-panel.badge>Nog niet op de website</x-panel.badge>
                    @endif
                </td>
                <td class="panel-table__cell" data-label="Acties">
                    <div class="panel-actions">
                        <x-button :href="route('panel.editor.show', [$event, $page->value])" variant="secondary small" :aria-label="'Bewerken: '.$page->label()">Bewerken</x-button>
                        <x-button :href="$live ? route($page->route()) : route('panel.pages.preview', [$event, $page->value])" variant="quiet small" target="_blank" rel="noopener" :aria-label="'Bekijken: '.$page->label()">Bekijken</x-button>
                    </div>
                </td>
            </tr>
        @endforeach
    </x-panel.table>
</x-layouts.panel>
