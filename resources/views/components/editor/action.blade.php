{{-- A button or link: as x-public.action, and in the editor without an address but also there while empty. --}}
@props(['editor', 'name', 'label', 'url', 'event' => null, 'button' => null])
@php
    // The same choice as x-public.action makes, on the address the placeholder stands for.
    $written = trim((string) $url);
    $target = (string) \App\Support\Content\EditionText::link($written);
    $discord = $written === '{discord}' || preg_match('~^https://(www\.)?discord\.(gg|com)/~i', $target) === 1;
    $asButton = $button ?? (preg_match('~^https?://~i', $target) === 1 && ! $discord) || $target === route('signup.create', absolute: false);
@endphp
@if ($editor->on)<a {{ $attributes->class($asButton ? ['button', 'button--large'] : ['public-section__link']) }}{{ $editor->field($name) }}>{{ $editor->text($label) }}</a>@else<x-public.action :label="$label" :url="$url" :event="$event" :button="$button" :attributes="$attributes" />@endif
