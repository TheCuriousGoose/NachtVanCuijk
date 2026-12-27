{{-- Words beside a photo. A very wide image is taken to be a logo and stands above the title instead. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    $image = $block->image();
    $logo = $image !== null && $image->width > 2.5 * $image->height;
    $photo = $logo ? null : $image;
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
@endphp
@if ($editor->on || filled($title) || filled($block->body) || $image !== null)
    <section{{ $editor->block($block) }} @class(['public-story', 'public-story--plain' => $photo === null, 'public-story--reverse' => $reverse && $photo !== null])>
        <x-editor.image :editor="$editor" name="image" :placeholder="! $logo" :image="$photo" class="public-story__image" sizes="(min-width: 52em) 60vw, 100vw" />
        <div class="public-story__inner">
            <div class="public-story__text">
                @if ($logo)
                    <x-editor.image :editor="$editor" name="image" :image="$image" class="public-story__logo" sizes="20rem" />
                @endif
                @if ($editor->on || filled($title))
                    <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
                @endif
                <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" />
                <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" class="public-story__link" />
            </div>
        </div>
    </section>
@endif
