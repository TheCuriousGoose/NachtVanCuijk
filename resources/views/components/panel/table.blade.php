@props(['headers' => [], 'paginator' => null, 'empty' => 'Geen resultaten.', 'stack' => false, 'label' => 'Tabel', 'emptyIcon' => null])
<div {{ $attributes->class(['panel-table', 'panel-table--stack' => $stack]) }}>
    @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
        <p class="panel-table__count">{{ $paginator->total() }} {{ $paginator->total() === 1 ? 'resultaat' : 'resultaten' }}</p>
    @endif

    <div class="panel-table__scroll" role="region" aria-label="{{ $label }}" tabindex="0">
        <table @class(['panel-table__table', 'panel-table__table--stack' => $stack])>
            <thead @class(['panel-table__head', 'panel-table__head--stack' => $stack])>
            <tr class="panel-table__row">
                @foreach ($headers as $header)
                    @php
                        $header = is_array($header) ? $header : ['label' => $header];
                    @endphp
                    <th scope="col" @class(['panel-table__heading', $header['class'] ?? null])>{{ $header['label'] }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody @class(['panel-table__body', 'panel-table__body--stack' => $stack])>
            @if ($slot->isEmpty())
                <tr class="panel-table__row">
                    <td class="panel-table__cell panel-table__cell--empty" colspan="{{ max(1, count($headers)) }}">
                        @if ($emptyIcon)
                            <x-icon :name="$emptyIcon" class="panel-table__empty-icon" />
                        @endif
                        {{ $empty }}
                    </td>
                </tr>
            @else
                {{ $slot }}
            @endif
            </tbody>
        </table>
    </div>

    {{-- withQueryString keeps the active filters in the page links. --}}
    {{ $paginator?->withQueryString()->links('pagination::panel') }}
</div>
