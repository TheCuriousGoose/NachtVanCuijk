{{-- Text of a block in the look of its place: Markdown, and in the editor also there while empty. --}}
@props(['editor', 'name', 'text', 'event' => null])
@if ($editor->on)<div {{ $attributes }}{{ $editor->field($name, 'rich') }}>{{ $editor->rich($text) }}</div>@elseif (filled($text))<div {{ $attributes }}>{{ \App\Support\Content\EditionText::html($text, $event) }}</div>@endif
