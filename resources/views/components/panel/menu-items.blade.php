@props(['items', 'label'])
@php
    [$kind, $target, $control] = explode(':', (string) session('menu_focus')) + ['', '', ''];
@endphp
<x-panel.table stack :label="$label" empty="Nog geen links." :headers="['Tekst', 'Gaat naar', 'Status', 'Acties']">
    @foreach ($items as $item)
        @php
            $problem = \App\Support\Settings\MenuLink::problem($item->link);
            $name = $item->label;
            $done = $kind === 'item' && (int) $target === $item->id;
            // A move button at the end of the list cannot hold the focus; the other one does then.
            $focus = match (true) {
                ! $done => null,
                $control === 'up' && $loop->first => 'down',
                $control === 'down' && $loop->last => 'up',
                default => $control,
            };
            $described = $done ? 'menu-done' : null;
        @endphp
        <tr class="panel-table__row">
            <td class="panel-table__cell" data-label="Tekst">
                <div>
                    {{ $item->label }}
                    @if ($done)
                        <span class="menu-editor__done" id="menu-done" role="status">{{ session('success') }}</span>
                    @endif
                </div>
            </td>
            <td class="panel-table__cell" data-label="Gaat naar">
                {{-- One wrapper: on phones the cell is a row of its label and this. --}}
                <div class="menu-editor__target">
                    {{ \App\Support\Settings\MenuLink::describe($item->link) }}
                    @if ($item->link === 'page:home')
                        <span class="menu-editor__note">Alleen te zien op telefoons.</span>
                    @endif
                </div>
            </td>
            <td class="panel-table__cell" data-label="Status">
                <div>
                    @if (! $item->is_visible)
                        <x-panel.badge tone="warning">Verborgen</x-panel.badge>
                    @elseif ($problem !== null)
                        <x-panel.badge tone="warning">Niet te zien</x-panel.badge>
                    @else
                        <x-panel.badge tone="success">Zichtbaar</x-panel.badge>
                    @endif
                    @if ($problem !== null)
                        <span class="menu-editor__note">{{ $problem }}</span>
                    @endif
                </div>
            </td>
            <td class="panel-table__cell" data-label="Acties">
                <div class="panel-actions">
                    @foreach (['up' => ['Omhoog', $loop->first], 'down' => ['Omlaag', $loop->last]] as $direction => [$word, $stuck])
                        <form method="POST" action="{{ route('panel.menu.move', $item) }}">
                            @csrf
                            <input type="hidden" name="direction" value="{{ $direction }}">
                            <x-button variant="quiet small" :disabled="$stuck" :autofocus="$focus === $direction" :aria-describedby="$focus === $direction ? $described : null" :aria-label="$word.': '.$name">{{ $word }}</x-button>
                        </form>
                    @endforeach
                    <form method="POST" action="{{ route('panel.menu.visibility', $item) }}">
                        @csrf
                        <input type="hidden" name="visible" value="{{ $item->is_visible ? '0' : '1' }}">
                        <x-button variant="quiet small" :autofocus="$focus === 'visibility'" :aria-describedby="$focus === 'visibility' ? $described : null" :aria-label="($item->is_visible ? 'Verbergen: ' : 'Tonen: ').$name">{{ $item->is_visible ? 'Verbergen' : 'Tonen' }}</x-button>
                    </form>
                    <x-button :href="route('panel.menu.edit', $item)" variant="quiet small" :autofocus="$focus === 'edit'" :aria-describedby="$focus === 'edit' ? $described : null" :aria-label="'Bewerken: '.$name">Bewerken</x-button>
                    <x-panel.confirm :id="'delete-menu-'.$item->id" :action="route('panel.menu.destroy', $item)" method="DELETE" title="Link verwijderen?" label="Verwijderen" danger>
                        <p>{{ $name }} wordt weggehaald. Alleen even niet tonen kan met Verbergen.</p>
                    </x-panel.confirm>
                </div>
            </td>
        </tr>
    @endforeach
</x-panel.table>
