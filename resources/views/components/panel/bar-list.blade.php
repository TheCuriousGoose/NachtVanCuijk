@props(['rows'])
<ul {{ $attributes->class(['panel-bar-list']) }}>
    @foreach ($rows as $row)
        <li class="panel-bar-list__row">
            <span class="panel-bar-list__label">{{ $row['label'] }}</span>
            <x-panel.meter :value="$row['value']" :max="$row['max']" :tone="$row['tone'] ?? null" class="panel-bar-list__meter" />
            <span class="panel-bar-list__figure">{{ $row['figure'] }}</span>
        </li>
    @endforeach
</ul>
