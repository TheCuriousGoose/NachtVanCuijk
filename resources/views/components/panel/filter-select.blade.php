@props(['name', 'label', 'options' => [], 'all' => 'Alles', 'selected' => null])
@php
    $current = request()->query($name, $selected);
    $current = is_bool($current) ? (string) (int) $current : (is_scalar($current) ? (string) $current : '');
    $id = $name.'-filter';
    // A select without an "all" option is a chooser (the edition), never an active filter.
    $active = $all !== false && $current !== '';
@endphp
<div {{ $attributes->class(['panel-filter-select']) }}>
    <label @class(['panel-filter-select__label', 'panel-filter-select__label--active' => $active]) for="{{ $id }}">{{ $label }}</label>
    <select @class(['panel-filter-select__select', 'panel-filter-select__select--active' => $active]) name="{{ $name }}" id="{{ $id }}">
        @if ($all !== false)
            <option value="">{{ $all }}</option>
        @endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected($current === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
</div>
