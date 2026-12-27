{{-- For 500 and 503: no database, session, Vite manifest or routes, so nothing here can fail too. --}}
<!doctype html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ $title }} - Nacht Van Cuijk</title>
    <style>
        body { margin: 0; display: grid; place-content: center; min-height: 100vh; padding: 1.5rem; background: #130b24; color: #fbf6ff; font-family: Figtree, system-ui, sans-serif; line-height: 1.55; text-align: center; }
        h1 { margin: 0 0 0.75rem; font-size: 1.875rem; line-height: 1.15; }
        p { margin: 0 0 1rem; max-width: 40rem; }
        a { color: #ffc49b; }
    </style>
</head>
<body>
<main>
    <h1>{{ $title }}</h1>
    <p>{{ $message }}</p>
    <p><a href="/">Terug naar home</a></p>
</main>
</body>
</html>
