{{-- A block that shows nothing on the site right now, so that it can still be selected and written. --}}
@props(['editor', 'block', 'event', 'note', 'fallback'])
<section{{ $editor->block($block) }} class="public-section" data-editor-blank>
    <div class="public-section__inner">
        <h2 class="public-section__title"{{ $editor->field('title', hint: $fallback) }}>{{ $editor->text($block->title) }}</h2>
        <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-text--lead" />
        @if (in_array('button_label', $block->type->fields(), true))
            <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" />
        @endif
        {{ $editor->note(true, $note) }}
    </div>
</section>
