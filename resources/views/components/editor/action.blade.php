@props(['editor', 'name', 'label', 'url', 'event' => null, 'button' => null])
@php
    $written = trim((string) $url);
    $target = (string) \App\Support\Content\EventPlaceholders::link($written);
    $discord = $written === '{discord}' || preg_match('~^https://(www\.)?discord\.(gg|com)/~i', $target) === 1;
    $asButton = $button ?? (preg_match('~^https?://~i', $target) === 1 && ! $discord) || $target === route('signup.create', absolute: false);
@endphp
@if ($editor->on)<a {{ $attributes->class($asButton ? ['button', 'button--large'] : ['public-section__link']) }}{{ $editor->field($name) }}>{{ $editor->text($label) }}</a>@else<x-public.action :label="$label" :url="$url" :event="$event" :button="$button" :attributes="$attributes" />@endif
