@props(['name', 'logo', 'url' => null])
@php
    // Attribute escaping does not stop script URLs, so drop those.
    $href = filled($url) && ! preg_match('/^\s*(javascript|data|vbscript):/i', $url) ? $url : null;
@endphp
<article {{ $attributes->class(['public-sponsor-card']) }}>
    <a class="public-sponsor-card__link" @if ($href) href="{{ $href }}" target="_blank" rel="noopener noreferrer" @endif>
        <img class="public-sponsor-card__image" src="{{ asset($logo) }}" width="320" height="180" loading="lazy" alt="Logo van een sponsor">
        <h3 class="public-sponsor-card__name">{{ $name }}</h3>
    </a>
</article>
