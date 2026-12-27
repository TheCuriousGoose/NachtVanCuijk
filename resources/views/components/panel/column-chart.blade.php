@props(['points', 'summary', 'labelHeading' => 'Dag', 'valueHeading' => 'Aantal'])
@php
    $max = max(1, collect($points)->max('value'));
@endphp
<figure {{ $attributes->class(['panel-column-chart']) }}>
    <div class="panel-column-chart__chart" aria-hidden="true">
        <span class="panel-column-chart__max">{{ $max }}</span>
        <ol class="panel-column-chart__plot">
            @foreach ($points as $point)
                <li class="panel-column-chart__column" title="{{ $point['label'] }}: {{ $point['value'] }}">
                    <span class="panel-column-chart__bar" style="--share: {{ round($point['value'] / $max, 4) }}"></span>
                </li>
            @endforeach
        </ol>
        <p class="panel-column-chart__axis">
            <span>{{ $points[0]['label'] }}</span>
            @if (count($points) > 1)
                <span>{{ $points[count($points) - 1]['label'] }}</span>
            @endif
        </p>
    </div>
    <figcaption class="panel-column-chart__summary">{{ $summary }}</figcaption>
    <details class="panel-column-chart__details">
        <summary class="panel-column-chart__toggle">Als tabel</summary>
        <table class="panel-column-chart__table">
            <thead>
            <tr>
                <th scope="col" class="panel-column-chart__cell">{{ $labelHeading }}</th>
                <th scope="col" class="panel-column-chart__cell panel-column-chart__cell--number">{{ $valueHeading }}</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($points as $point)
                <tr>
                    <td class="panel-column-chart__cell">{{ $point['label'] }}</td>
                    <td class="panel-column-chart__cell panel-column-chart__cell--number">{{ $point['value'] }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </details>
</figure>
