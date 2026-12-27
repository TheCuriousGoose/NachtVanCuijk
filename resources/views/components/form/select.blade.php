@aware(['name' => null, 'required' => false, 'hint' => null, 'for' => null])
@props(['name' => null, 'required' => false, 'for' => null, 'options' => [], 'selected' => null, 'placeholder' => 'Maak een keuze'])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id') ?? $for ?? str_replace('.', '-', $key);
    $invalid = $errors->has($key);
    $describedBy = trim(implode(' ', array_filter([
        $attributes->get('aria-describedby'),
        filled($hint) ? $id.'-hint' : null,
        $invalid ? $id.'-error' : null,
    ])));
    $current = old($key, $selected);
    $current = is_bool($current) ? (string) (int) $current : (is_scalar($current) ? (string) $current : null);
@endphp
<select name="{{ $name }}" id="{{ $id }}"
    @required($required)
    @if ($invalid) aria-invalid="true" @endif
    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->except(['id', 'aria-describedby'])->class(['form-select']) }}>
    @if ($placeholder !== false)
        <option value="">{{ $placeholder }}</option>
    @endif
    @foreach ($options as $value => $text)
        <option value="{{ $value }}" @selected($current === (string) $value)>{{ $text }}</option>
    @endforeach
    {{ $slot }}
</select>
