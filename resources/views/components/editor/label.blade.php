{{-- The text on the button of a block that always has one. --}}
@props(['editor', 'block', 'event' => null])
@if ($editor->on)<span{{ $editor->field('button_label', hint: $block->type->buttonFallback()) }}>{{ $editor->text($block->button_label) }}</span>@else{{ filled($block->button_label) ? \App\Support\Content\EditionText::plain($block->button_label, $event) : $block->type->buttonFallback() }}@endif
