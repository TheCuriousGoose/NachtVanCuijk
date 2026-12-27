@props(['name', 'label', 'value' => '1', 'checked' => false])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = str_replace('.', '-', $key).'-'.$value;
    // After a failed submit the old input wins, also when every box was unticked.
    $isChecked = session()->hasOldInput()
        ? in_array((string) $value, array_map('strval', array_filter((array) old($key, []), 'is_scalar')), true)
        : (bool) $checked;
@endphp
<label {{ $attributes->only('class')->class(['form-checkbox']) }} for="{{ $id }}">
    <input class="form-checkbox__input" type="checkbox" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @checked($isChecked) {{ $attributes->except('class') }}>
    <span class="form-checkbox__label">{{ $label }}</span>
</label>
