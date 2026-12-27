{{--
    A column per day. The drawing is hidden from screen readers; the summary and the table give the same data.
    Points, oldest first: ['label' => string, 'value' => int].
--}}
@props(['points', 'summary', 'labelHeading' => 'Dag', 'valueHeading' => 'Aantal'])
@php
    $max = max(1, collect($points)->max('value'));
@endphp
<figure {{ $attributes->class(['panel-columns']) }}>
    <div class="panel-columns__chart" aria-hidden="true">
        <span class="panel-columns__max">{{ $max }}</span>
        <ol class="panel-columns__plot">
            @foreach ($points as $point)
                <li class="panel-columns__column" title="{{ $point['label'] }}: {{ $point['value'] }}">
                    <span class="panel-columns__bar" style="--share: {{ round($point['value'] / $max, 4) }}"></span>
                </li>
            @endforeach
        </ol>
        <p class="panel-columns__axis">
            <span>{{ $points[0]['label'] }}</span>
            @if (count($points) > 1)
                <span>{{ $points[count($points) - 1]['label'] }}</span>
            @endif
        </p>
    </div>
    <figcaption class="panel-columns__summary">{{ $summary }}</figcaption>
    <details class="panel-columns__details">
        <summary class="panel-columns__toggle">Als tabel</summary>
        <table class="panel-columns__table">
            <thead>
            <tr>
                <th scope="col" class="panel-columns__cell">{{ $labelHeading }}</th>
                <th scope="col" class="panel-columns__cell panel-columns__cell--number">{{ $valueHeading }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($points as $point)
                <tr>
                    <td class="panel-columns__cell">{{ $point['label'] }}</td>
                    <td class="panel-columns__cell panel-columns__cell--number">{{ $point['value'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </details>
</figure>
