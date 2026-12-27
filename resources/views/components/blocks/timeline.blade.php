@props(['block', 'event', 'data', 'page' => 'about', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
@endphp
@if ($data['timelineItems']->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-section">
        <div class="public-section__inner">
            <h2 class="public-section__title"{{ $editor->field('title', hint: 'Tijdlijn') }}>{{ $editor->text($block->title, 'Tijdlijn') }}</h2>
            <x-editor.rich-text :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-rich-text--lead" />
            <x-public.timeline :items="$data['timelineItems']" class="public-timeline--spaced" />
        </div>
    </section>
@elseif ($editor->on)
    <x-editor.empty-block :editor="$editor" :block="$block" :event="$event" fallback="Tijdlijn" note="De tijdlijn is nog leeg." />
@endif
