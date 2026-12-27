@aware(['name' => null, 'required' => false, 'hint' => null, 'for' => null])
@props(['name' => null, 'required' => false, 'for' => null, 'type' => 'text', 'value' => null, 'variant' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id') ?? $for ?? str_replace('.', '-', $key);
    $invalid = $errors->has($key);
    $describedBy = trim(implode(' ', array_filter([
        $attributes->get('aria-describedby'),
        filled($hint) ? $id.'-hint' : null,
        $invalid ? $id.'-error' : null,
    ])));
    // Passwords and files are never sent back to the browser.
    $current = in_array($type, ['password', 'file'], true) ? null : old($key, $value);
    $current = is_array($current) ? null : $current;
    if ($current instanceof DateTimeInterface) {
        $current = $current->format($type === 'datetime-local' ? 'Y-m-d\\TH:i' : 'Y-m-d');
    }
@endphp
<input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}"
    @if ($current !== null) value="{{ $current }}" @endif
    @required($required)
    @if ($invalid) aria-invalid="true" @endif
    @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    {{ $attributes->except(['id', 'aria-describedby'])->class(['form-input', 'form-input--'.$variant => filled($variant)]) }}>
