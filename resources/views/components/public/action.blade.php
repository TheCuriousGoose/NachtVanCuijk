{{-- A button or link written in the panel. Signing up and other sites get a button, other pages a text link.
     Renders nothing without a label and a safe address. --}}
@props(['label', 'url', 'event' => null, 'button' => null])
@php
    $text = \App\Support\EditionText::plain($label, $event);
    $url = trim((string) $url);
    $safe = preg_match('~^(/(?![/\\\\])|https?://|mailto:)~i', $url) === 1;
    $external = preg_match('~^https?://~i', $url) === 1;
    $asButton = $button ?? ($external && ! str_contains($url, 'discord.gg')) || $url === '/inschrijven';
    // Own paths go through url(), so the site also works in a subfolder.
    $href = str_starts_with($url, '/') ? url($url) : $url;
@endphp
@if ($safe && trim($text) !== '')
    <a href="{{ $href }}" @if ($external) target="_blank" rel="noopener noreferrer" @endif {{ $attributes->class($asButton ? ['button', 'button--large'] : ['public-section__link']) }}>{{ $text }}</a>
@endif
