@props([
    'title' => null,
    'overlay' => false,
    'event' => null,
    'preview' => false,
    'description' => null,
])
@php
    // The capital V is how the titles have always been written; a chosen name is used as typed.
    $siteName = $site->chosen('organisation_name') ?? 'Nacht Van Cuijk';
    $pageTitle = filled($title) ? $title.' - '.$siteName : $siteName;
    $canonical = url()->current();
    $shareImage = asset('images/share.jpg');
    $description = $description ?: 'De Nacht van Cuijk is een game-evenement dat twee keer per jaar wordt gehouden op het KW1C in Cuijk. Het doel is dan om iedereen bij elkaar te brengen over een gezamenlijke hobby. Het wordt met volle inzet georganiseerd door leerlingen van Koning Willem 1 College. De Nacht van Cuijk is voor het eerst georganiseerd in 2009.';
@endphp
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $description }}">
    <meta name="author" content="NachtVanCuijk">
    <meta name="keywords" content="NachtVanCuijk, nachtvancuijk, de nachtvancuijk, nacht van cuijk, de nacht van cuijk, gamen, event, game event, kw1c, Koning Willem 1 College, nacht">
    <meta name="publisher" content="NachtVanCuijk">
    <meta name="robots" content="{{ $preview ? 'noindex, nofollow' : 'index, follow' }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $shareImage }}">
    <meta name="twitter:site" content="nachtvancuijk.nl">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:site_name" content="NachtVanCuijk">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="nl_NL">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta name="theme-color" content="#130b24">
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logo.ico') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (! $preview && request()->routeIs('home'))
        <x-public.event-structured-data :event="$event" />
    @endif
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
