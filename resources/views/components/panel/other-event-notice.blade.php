@props(['event', 'route'])
@if ($event)
    <x-alert>Je bekijkt {{ $event->select_label }}, niet de editie waarin je werkt. <a href="{{ route($route) }}">Terug naar je eigen editie</a></x-alert>
@endif
