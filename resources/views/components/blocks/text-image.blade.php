@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $image = $block->image();
    $logo = $image !== null && $image->width > 2.5 * $image->height;
    $photo = $logo ? null : $image;
    $title = \App\Support\Content\EventPlaceholders::plain($block->title, $event);
@endphp
@if ($editor->on || filled($title) || filled($block->body) || $image !== null)
    <section{{ $editor->block($block) }} @class(['public-text-image', 'public-text-image--plain' => $photo === null, 'public-text-image--reverse' => $reverse && $photo !== null])>
        <x-editor.image :editor="$editor" name="image" :placeholder="! $logo" :image="$photo" class="public-text-image__image" sizes="(min-width: 52em) 60vw, 100vw" />
        <div class="public-text-image__inner">
            <div class="public-text-image__text">
                @if ($logo)
                    <x-editor.image :editor="$editor" name="image" :image="$image" class="public-text-image__logo" sizes="20rem" />
                @endif
                @if ($editor->on || filled($title))
                    <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
                @endif
                <x-editor.rich-text :editor="$editor" name="body" :text="$block->body" :event="$event" />
                <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" class="public-text-image__link" />
            </div>
        </div>
    </section>
@endif
