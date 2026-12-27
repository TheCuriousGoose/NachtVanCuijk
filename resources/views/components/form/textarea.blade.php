{{-- The textarea inside <x-form.field>, which gives it the name, the label, the hint and the error. --}}
@aware(['name' => null, 'required' => false, 'hint' => null])
@props(['name' => null, 'required' => false, 'value' => null, 'rows' => 4])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = str_replace('.', '-', $key);
    $invalid = $errors->has($key);
    $describedBy = trim(implode(' ', array_filter([filled($hint) ? $id.'-hint' : null, $invalid ? $id.'-error' : null])));
@endphp
<textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}" @required($required)
    @if ($invalid) aria-invalid="true" @endif
    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->class(['form-input', 'form-input--area']) }}>{{ old($key, $value) }}</textarea>
