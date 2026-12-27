@aware(['name' => null, 'required' => false, 'hint' => null, 'for' => null])
@props([
    'name' => null, 'required' => false, 'for' => null, 'current' => null, 'alt' => 'Huidige afbeelding',
    'types' => 'JPG, PNG of WebP, maximaal 15 MB. Een foto van je telefoon kan zo.', 'accept' => 'image/jpeg,image/png,image/webp',
])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id') ?? $for ?? str_replace('.', '-', $key);
    $invalid = $errors->has($key);
    $describedBy = trim(implode(' ', array_filter([
        $attributes->get('aria-describedby'),
        filled($hint) ? $id.'-hint' : null,
        filled($types) ? $id.'-types' : null,
        $invalid ? $id.'-error' : null,
    ])));
@endphp
<div class="form-image">
    @if (filled($current))
        <span class="form-image__frame">
            <img class="form-image__preview" src="{{ asset($current) }}" width="320" height="180" alt="{{ $alt }}">
        </span>
    @endif
    {{-- When there is already an image, choosing a new one is never required. --}}
    <input type="file" name="{{ $name }}" id="{{ $id }}" accept="{{ $accept }}"
        @required($required && blank($current))
        @if ($invalid) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except(['id', 'aria-describedby'])->class(['form-image__input']) }}>
    @if (filled($types))
        <p class="form-image__types" id="{{ $id }}-types">{{ $types }}</p>
    @endif
</div>
