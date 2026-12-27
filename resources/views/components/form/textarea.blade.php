@aware(['name' => null, 'required' => false, 'hint' => null])
@props(['name' => null, 'required' => false, 'value' => null, 'rows' => 4])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = str_replace('.', '-', $key);
    $invalid = $errors->has($key);
    $describedBy = trim(implode(' ', array_filter([filled($hint) ? $id.'-hint' : null, $invalid ? $id.'-error' : null])));
    // A crafted request can send a list where text is asked.
    $current = old($key, $value);
    $current = is_array($current) ? null : $current;
@endphp
<textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}" @required($required)
    @if ($invalid) aria-invalid="true" @endif
    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->class(['form-input', 'form-input--area']) }}>{{ $current }}</textarea>
