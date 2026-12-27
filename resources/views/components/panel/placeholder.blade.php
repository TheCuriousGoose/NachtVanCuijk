@props(['title'])
<x-panel.page-header :title="$title" />
<div {{ $attributes->class(['panel-placeholder']) }}>
    @if ($slot->isEmpty())
        <p class="panel-placeholder__text">Deze pagina is nog niet beschikbaar.</p>
    @else
        {{ $slot }}
    @endif
</div>
