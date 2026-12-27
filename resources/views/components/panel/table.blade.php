@props(['headers' => [], 'paginator' => null, 'empty' => 'Geen resultaten.', 'stack' => false, 'label' => 'Tabel', 'emptyIcon' => null, 'noun' => ['resultaat', 'resultaten']])
@php
    $wide = $stack === 'wide';
@endphp
<div {{ $attributes->class(['panel-table', 'panel-table--stack' => $stack && ! $wide, 'panel-table--stack-wide' => $wide]) }}>
    @if ($paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
        <p class="panel-table__count">{{ $paginator->total() }} {{ $noun[$paginator->total() === 1 ? 0 : 1] }}</p>
    @endif

    <div class="panel-table__scroll" role="region" aria-label="{{ $label }}" tabindex="0">
        <table @class(['panel-table__table', 'panel-table__table--stack' => $stack && ! $wide, 'panel-table__table--stack-wide' => $wide])>
            <thead @class(['panel-table__head', 'panel-table__head--stack' => $stack && ! $wide, 'panel-table__head--stack-wide' => $wide])>
            <tr class="panel-table__row">
                @foreach ($headers as $header)
                    @php
                        $header = is_array($header) ? $header : ['label' => $header];
                    @endphp
                    <th scope="col" @class(['panel-table__heading', $header['class'] ?? null])>{{ $header['label'] }}</th>
                @endforeach
            </tr>
            </thead>
            <tbody @class(['panel-table__body', 'panel-table__body--stack' => $stack && ! $wide, 'panel-table__body--stack-wide' => $wide])>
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

    {{ $paginator?->withQueryString()->links('pagination::panel') }}
</div>
