@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $busy = $data['signupCount'] >= 50 ? $block->items->first() : null;
    $count = fn (?string $text): ?string => $editor->on || $text === null ? $text : str_replace('{aanmeldingen}', (string) $data['signupCount'], $text);
    $shownTitle = $count(filled($busy?->title) ? $busy->title : $block->title);
    $title = \App\Support\Content\EventPlaceholders::plain($shownTitle, $event);
    $body = $count(filled($busy?->body) ? $busy->body : $block->body);
    $image = $block->image();
    $titleField = $editor->on && filled($busy?->title) ? $editor->path($busy, 'title') : 'title';
    $bodyField = $editor->on && filled($busy?->body) ? $editor->path($busy, 'body') : 'body';
@endphp
@if ($editor->on || ($event?->signups_open && (filled($title) || filled($body))))
    <section{{ $editor->block($block) }} @class(['public-call-to-action', 'public-call-to-action--plain' => $image === null])>
        {{ $editor->note(! $event?->signups_open, 'Alleen zichtbaar als de inschrijving open is.') }}<x-editor.image :editor="$editor" name="image" :image="$image" class="public-call-to-action__image" />
        @if ($editor->on || filled($title))
            <h2 class="public-call-to-action__title public-worn"{{ $editor->field($titleField) }}>{{ $editor->text($shownTitle) }}</h2>
        @endif
        <x-editor.rich-text :editor="$editor" :name="$bodyField" :text="$body" :event="$event" class="public-call-to-action__text" />
        <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" class="public-call-to-action__action" />
    </section>
@endif
