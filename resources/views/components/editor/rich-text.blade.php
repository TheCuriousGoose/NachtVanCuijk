@props(['editor', 'name', 'text', 'event' => null])
@if ($editor->on)<div {{ $attributes->class(['public-rich-text']) }}{{ $editor->field($name, 'rich') }}>{{ $editor->rich($text) }}</div>@else<x-public.rich-text :text="$text" :event="$event" :attributes="$attributes" />@endif
