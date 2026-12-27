@props(['title' => null])
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ filled($title) ? $title.' - ' : '' }}Beheer - Nacht van Cuijk</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/panel/logo.ico') }}">
    @vite(['resources/css/panel.css', 'resources/js/panel.js'])
    @stack('head')
</head>
<body {{ $attributes->class(['panel-layout']) }}>
    <a class="panel-layout__skip" href="#content">Naar de inhoud</a>
    <x-panel.nav />
    <main class="panel-layout__content" id="content" tabindex="-1">
        {{ $slot }}
    </main>
    <p class="panel-layout__live" role="status" data-live></p>
    @stack('scripts')
</body>
</html>
