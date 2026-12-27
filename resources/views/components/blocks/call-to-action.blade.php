{{-- From 50 signups on, the item's title and text take over. --}}
@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    $busy = $data['signupCount'] >= 50 ? $block->items->first() : null;
    // The editor shows the placeholder as written.
    $count = fn (?string $text): ?string => $editor->on || $text === null ? $text : str_replace('{aanmeldingen}', (string) $data['signupCount'], $text);
    $shownTitle = $count(filled($busy?->title) ? $busy->title : $block->title);
    $title = \App\Support\Content\EditionText::plain($shownTitle, $event);
    $body = $count(filled($busy?->body) ? $busy->body : $block->body);
    $image = $block->image();
    $titleField = $editor->on && filled($busy?->title) ? $editor->path($busy, 'title') : 'title';
    $bodyField = $editor->on && filled($busy?->body) ? $editor->path($busy, 'body') : 'body';
@endphp
@if ($editor->on || ($event?->signups_open && (filled($title) || filled($body))))
    <section{{ $editor->block($block) }} @class(['public-cta', 'public-cta--plain' => $image === null])>
        {{ $editor->note(! $event?->signups_open, 'Alleen zichtbaar als de inschrijving open is.') }}<x-editor.image :editor="$editor" name="image" :image="$image" class="public-cta__image" />
        @if ($editor->on || filled($title))
            <h2 class="public-cta__title public-worn"{{ $editor->field($titleField) }}>{{ $editor->text($shownTitle) }}</h2>
        @endif
        <x-editor.rich :editor="$editor" :name="$bodyField" :text="$body" :event="$event" class="public-cta__text" />
        <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" class="public-cta__action" />
    </section>
@endif
