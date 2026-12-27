{{-- Text written in the panel: Markdown with the edition's date, time and so on filled in. --}}
@props(['text', 'event' => null])
@if (filled($text))
    <div {{ $attributes->class(['public-text']) }}>{{ \App\Support\Content\EditionText::html($text, $event) }}</div>
@endif
