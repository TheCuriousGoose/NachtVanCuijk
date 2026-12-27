@props(['name', 'label' => null, 'required' => false, 'hint' => null, 'for' => null, 'variant' => null, 'error' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $for ?? str_replace('.', '-', $key);
    $variant = filled($variant) ? $variant : null;
@endphp
<div {{ $attributes->class(['form-field', 'form-field--'.$variant => $variant]) }}>
    @if (filled($label))
        <label @class(['form-field__label', 'form-field__label--'.$variant => $variant]) for="{{ $id }}">{{ $label }}@if ($required)<span class="form-field__required">(verplicht)</span>@endif</label>
    @endif
    @if (filled($hint))
        <p class="form-field__hint" id="{{ $id }}-hint">{{ $hint }}</p>
    @endif
    {{ $slot }}
    @error($key)
        <span class="form-field__error" id="{{ $id }}-error">{{ $error ?? $message }}</span>
    @enderror
</div>
