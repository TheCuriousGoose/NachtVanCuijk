@props(['event', 'pages'])
@php
    $count = fn (int $number, string $one, string $more) => $number.' '.($number === 1 ? $one : $more);
@endphp
@if ($pages !== [])
    <p class="pages__edition">Wat hier staat is van de website af, in alle edities. Er wordt niets vanzelf verwijderd.</p>
@endif
<x-panel.table stack label="Prullenbak" :headers="['Pagina', 'In de prullenbak sinds']" empty="De prullenbak is leeg.">
    @foreach ($pages as ['page' => $page, 'usage' => $usage, 'by' => $by])
        @php($title = $page->label())
        <tr class="panel-table__row">
            <td class="panel-table__cell pages__cell" data-label="Pagina">
                <div class="pages__page">
                    <span class="pages__title">{{ $title }}</span>
                    <span class="pages__address">/{{ $page->restore_slug }}</span>
                    <div class="pages__actions">
                        <form method="POST" action="{{ route('panel.pages.restore', [$event, $page->key()]) }}">
                            @csrf
                            <x-button variant="quiet small" :aria-label="'Terugzetten: '.$title">Terugzetten</x-button>
                        </form>
                        <x-panel.confirm :id="'delete-'.$page->key()" :action="route('panel.pages.destroy', [$event, $page->key()])" method="DELETE"
                            :title="$title.' voorgoed verwijderen?'" label="Voorgoed verwijderen" confirm="Voorgoed verwijderen" danger>
                            <p>Dit verdwijnt voorgoed, uit alle edities:</p>
                            <ul>
                                <li>{{ $count($usage['blocks'], 'blok', 'blokken') }}</li>
                                <li>{{ $count($usage['photos'], 'foto', "foto's") }}</li>
                                <li>{{ $count($usage['links'], 'link in het menu of de footer', 'links in het menu of de footer') }}</li>
                            </ul>
                        </x-panel.confirm>
                    </div>
                </div>
            </td>
            <td class="panel-table__cell" data-label="In de prullenbak sinds">
                <span>{{ $page->trashed_at->translatedFormat('j M Y, H:i') }}@if ($by !== null) <span class="pages__by">door {{ $by }}</span>@endif</span>
            </td>
        </tr>
    @endforeach
</x-panel.table>
