{{-- A long text with subheadings and lists, such as the terms. --}}
@props(['block', 'event', 'data' => [], 'page' => 'terms', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
@endphp
@if ($editor->on || filled($title) || filled($block->body))
    <section{{ $editor->block($block) }} @class(['public-section', 'public-section--page' => $heading === 'h1'])>
        <div class="public-section__inner public-section__inner--narrow prose">
            @if ($editor->on || filled($title))
                <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
            @endif
            <x-editor.copy :editor="$editor" name="body" :text="$block->body" :event="$event" />
        </div>
    </section>
@endif
