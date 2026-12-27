@props(['name', 'logo', 'url' => null])
@php
    // Attribute escaping does not stop script URLs, so drop those.
    $href = filled($url) && ! preg_match('/^\s*(javascript|data|vbscript):/i', $url) ? $url : null;

    $picture = \App\Support\Images\PageImage::for($logo);
    $sources = $picture !== null && str_contains($picture->srcset, ',')
        ? new \Illuminate\Support\HtmlString(' srcset="'.e($picture->srcset).'" sizes="8.5rem"')
        : '';
@endphp
<article {{ $attributes->class(['public-sponsor-card']) }}>
    <a class="public-sponsor-card__link" @if ($href) href="{{ $href }}" target="_blank" rel="noopener noreferrer" @endif>
        <img class="public-sponsor-card__image" src="{{ asset($logo) }}"{{ $sources }} width="320" height="180" loading="lazy" alt="Logo van een sponsor">
        <h3 class="public-sponsor-card__name">{{ $name }}</h3>
    </a>
</article>
