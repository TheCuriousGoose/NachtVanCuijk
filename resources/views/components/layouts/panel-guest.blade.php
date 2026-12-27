@props(['title' => null])
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ filled($title) ? $title.' - ' : '' }}Panel - Nacht van Cuijk</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/panel/logo.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700;800&display=swap">
    @vite(['resources/css/panel.css', 'resources/js/panel.js'])
    @stack('head')
</head>
<body {{ $attributes }}>
    <main class="panel-guest-layout">
        <div class="panel-guest-layout__box">
            <div class="panel-guest-layout__logo">
                <img class="panel-guest-layout__logo-image" src="{{ asset('images/panel/logo.png') }}" width="402" height="125" alt="Nacht van Cuijk">
            </div>
            {{ $slot }}
        </div>
    </main>
    @stack('scripts')
</body>
</html>
