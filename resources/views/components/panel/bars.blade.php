{{--
    One bar per named row, all from the same baseline, with the figure as text.
    Rows: ['label' => string, 'value' => int, 'max' => int, 'figure' => string, 'tone' => null|'warning'].
--}}
@props(['rows'])
<ul {{ $attributes->class(['panel-bars']) }}>
    @foreach ($rows as $row)
        <li class="panel-bars__row">
            <span class="panel-bars__label">{{ $row['label'] }}</span>
            <x-panel.meter :value="$row['value']" :max="$row['max']" :tone="$row['tone'] ?? null" class="panel-bars__meter" />
            <span class="panel-bars__figure">{{ $row['figure'] }}</span>
        </li>
    @endforeach
</ul>
