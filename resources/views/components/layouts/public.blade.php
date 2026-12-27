@props([
    'title' => null,
    /* The header lies over the photo that starts the page. */
    'overlay' => false,
    /* The edition whose address the footer shows; the current one when not given. */
    'event' => null,
    /* The panel's preview of a page: marked, and kept out of search engines. */
    'preview' => false,
    'description' => 'De Nacht van Cuijk is een game-evenement dat twee keer per jaar wordt gehouden op De KW1C in Cuijk. Het doel is dan om iedereen bij elkaar te brengen over een gezamenlijke hobby. Het wordt met vol trusts georganiseerd door leerlingen van Koning Willem 1 College. De Nacht van Cuijk is voor het eerst georganiseerd in 2009.',
])
@php
    // The capital V is how the titles have always been written; a chosen name is used as typed.
    $siteName = app(\App\Services\Settings\SiteSettings::class)->chosen('organisation_name') ?? 'Nacht Van Cuijk';
    $pageTitle = filled($title) ? $title.' - '.$siteName : $siteName;
    $canonical = url()->current();
    $shareImage = asset('images/logo.png');
@endphp
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="author" content="NachtVanCuijk">
    <meta name="keywords" content="NachtVanCuijk, nachtvancuijk, de nachtvancuijk, nacht van cuijk, de nacht van cuijk, gamen, event, game event, kw1c, koning willen 1 college, nacht">
    <meta name="publisher" content="NachtVanCuijk">
    <meta name="robots" content="{{ $preview ? 'noindex, nofollow' : 'index, follow' }}">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:image" content="{{ $shareImage }}">
    <meta name="twitter:site" content="nachtvancuijk.nl">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:site_name" content="NachtVanCuijk">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="nl_NL">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="theme-color" content="#130b24">
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logo.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Dela+Gothic+One&family=Figtree:wght@400;500;600;700&display=swap">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body {{ $attributes->class(['public-body']) }}>
<div class="public-layout">
    <a class="public-layout__skip" href="#main">Naar de inhoud</a>
    @if ($preview)
        <p class="public-layout__preview">Voorbeeld van {{ $event?->select_label ?? 'de website' }}. Alleen zichtbaar voor de organisatie.</p>
    @endif
    <x-public.nav :overlay="$overlay" />
    <main class="public-layout__main" id="main">
        {{ $slot }}
    </main>
    <x-public.footer :event="$event" />
</div>
@stack('scripts')
</body>
</html>
