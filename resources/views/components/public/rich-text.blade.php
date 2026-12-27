@props(['text', 'event' => null])
@if (filled($text))
    <div {{ $attributes->class(['public-rich-text']) }}>{{ \App\Support\Content\EventPlaceholders::html($text, $event) }}</div>
@endif
