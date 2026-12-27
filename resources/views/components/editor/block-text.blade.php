@props(['editor', 'name', 'text', 'event' => null])
@if ($editor->on)<div {{ $attributes }}{{ $editor->field($name, 'rich') }}>{{ $editor->rich($text) }}</div>@elseif (filled($text))<div {{ $attributes }}>{{ \App\Support\Content\EventPlaceholders::html($text, $event) }}</div>@endif
