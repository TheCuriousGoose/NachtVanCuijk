@props(['event', 'row'])
@php
    $title = $row['title'];
    $editor = route('panel.editor.show', [$event, $row['key']]);
@endphp
<tr class="panel-table__row">
    <td class="panel-table__cell page-list__cell" data-label="Pagina">
        <div class="page-list__page">
            <a class="page-list__title" href="{{ $editor }}">{{ $title }}</a>
            <span class="page-list__address">{{ $row['path'] }}</span>
            @if ($row['standard'])
                <span class="page-list__fixed"><x-icon name="lock" /> Hoort vast bij de site</span>
            @endif
            @foreach ($row['warnings'] as $warning)
                <span class="page-list__broken">{{ $warning }}</span>
            @endforeach
            <div class="page-list__actions">
                <x-button :href="$editor" variant="quiet small" :aria-label="'Bewerken: '.$title">Bewerken</x-button>
                <x-button :href="$row['viewUrl']" variant="quiet small" target="_blank" :aria-label="'Bekijken: '.$title">Bekijken</x-button>
                <x-button :href="route('panel.pages.edit', [$event, $row['key']])" variant="quiet small" :aria-label="'Instellingen: '.$title">Instellingen</x-button>
                @unless ($row['standard'])
                    <form method="POST" action="{{ route('panel.pages.duplicate', [$event, $row['key']]) }}">
                        @csrf
                        <x-button variant="quiet small" :aria-label="'Dupliceren: '.$title">Dupliceren</x-button>
                    </form>
                @endunless
                @if ($row['canHide'])
                    <form method="POST" action="{{ route('panel.pages.visibility', [$event, $row['key']]) }}">
                        @csrf
                        <input type="hidden" name="visible" value="{{ $row['hidden'] ? 1 : 0 }}">
                        <x-button variant="quiet small" :aria-label="($row['hidden'] ? 'Tonen: ' : 'Verbergen: ').$title">{{ $row['hidden'] ? 'Tonen' : 'Verbergen' }}</x-button>
                    </form>
                @endif
                @unless ($row['standard'])
                    <x-panel.confirm :id="'trash-'.$row['key']" :action="route('panel.pages.trash', [$event, $row['key']])" method="DELETE"
                        :title="$title.' naar de prullenbak?'" label="Prullenbak" confirm="Naar de prullenbak">
                        <p>De pagina gaat van de website, in alle edities. Je kunt hem later terugzetten.</p>
                    </x-panel.confirm>
                @endunless
            </div>
        </div>
    </td>
    <td class="panel-table__cell" data-label="Status"><x-panel.badge :tone="$row['status'][0]">{{ $row['status'][1] }}</x-panel.badge></td>
    <td class="panel-table__cell" data-label="In menu">{{ $row['menu'] }}</td>
    <td class="panel-table__cell" data-label="Laatst aangepast">
        @if ($row['changed'] === null)
            <span class="page-list__unchanged">Nog niet</span>
        @else
            <span>{{ $row['changed']['at']->translatedFormat('j M Y, H:i') }}@if ($row['changed']['by'] !== null) <span class="page-list__by">door {{ $row['changed']['by'] }}</span>@endif</span>
        @endif
    </td>
</tr>
