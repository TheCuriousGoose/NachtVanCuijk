<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Te groot - Nacht van Cuijk</title>
    @vite(['resources/css/panel.css'])
</head>
<body>
<main class="panel-too-large">
    <h1 class="panel-too-large__title">Dit is te groot om te versturen</h1>
    <p>Er is niets opgeslagen. De foto's zijn samen groter dan de server aanneemt.</p>
    <p>Ga terug, kies minder of kleinere foto's en sla opnieuw op. Een foto mag hooguit 15 MB zijn.</p>
    <p><a href="{{ url()->previous(url('panel')) }}">Terug</a></p>
</main>
</body>
</html>
