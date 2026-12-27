{{-- The body of a block: as x-public.rich-text, and in the editor also there while empty. --}}
@props(['editor', 'name', 'text', 'event' => null])
@if ($editor->on)<div {{ $attributes->class(['public-text']) }}{{ $editor->field($name, 'rich') }}>{{ $editor->rich($text) }}</div>@else<x-public.rich-text :text="$text" :event="$event" :attributes="$attributes" />@endif
