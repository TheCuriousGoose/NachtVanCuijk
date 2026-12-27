{{-- One headline number with the question it answers as its label. At most one hero per page. --}}
@props(['label', 'value', 'hero' => false, 'icon' => null])
<div {{ $attributes->class(['panel-stat', 'panel-stat--hero' => $hero]) }}>
    <p class="panel-stat__label">
        {{ $label }}
        @if ($icon)
            <x-icon :name="$icon" class="panel-stat__icon" />
        @endif
    </p>
    <p class="panel-stat__value">{{ $value }}</p>
    @if (! $slot->isEmpty())
        <div class="panel-stat__detail">{{ $slot }}</div>
    @endif
</div>
