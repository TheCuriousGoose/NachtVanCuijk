{{-- A button or link written in the panel. Signing up and other sites get a button, other pages a text link.
     Renders nothing without a label and a safe address. --}}
@props(['label', 'url', 'event' => null, 'button' => null])
@php
    $text = \App\Support\Content\EditionText::plain($label, $event);
    $written = trim((string) $url);
    // A placeholder such as {discord} is filled in; an empty setting leaves nothing to show.
    $url = (string) \App\Support\Content\EditionText::link($written);
    $discord = $written === '{discord}' || preg_match('~^https://(www\.)?discord\.(gg|com)/~i', $url) === 1;
    $safe = preg_match('~^(/(?![/\\\\])|https?://|mailto:)~i', $url) === 1;
    $external = preg_match('~^https?://~i', $url) === 1;
    $asButton = $button ?? ($external && ! $discord) || $url === route('signup.create', absolute: false);
    // Own paths go through url(), so the site also works in a subfolder.
    $href = str_starts_with($url, '/') ? url($url) : $url;
@endphp
@if ($safe && trim($text) !== '')
    <a href="{{ $href }}" @if ($external) target="_blank" rel="noopener noreferrer" @endif {{ $attributes->class($asButton ? ['button', 'button--large'] : ['public-section__link']) }}>{{ $text }}</a>
@endif
