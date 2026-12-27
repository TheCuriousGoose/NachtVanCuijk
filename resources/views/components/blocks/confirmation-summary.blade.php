{{-- What someone sees right after signing up. The preview and the editor show an example, never a visitor. --}}
@props(['block', 'event', 'data' => [], 'page' => 'confirmation', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    $preview = $data['preview'] ?? false;
    $ticket = $editor->on || $preview ? ['name' => 'Sam Voorbeeld', 'classroom' => '1.19C'] : ($data['ticket'] ?? null);
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
@endphp
<section{{ $editor->block($block) }} class="public-section public-section--page">
    <div class="public-section__inner public-section__inner--narrow confirmation">
        @if ($editor->on || filled($title))
            <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
        @endif
        @if ($event)
            <p class="confirmation__when">We zien je graag op {{ $event->formatted_date }} vanaf {{ $event->formatted_time }}</p>
        @endif
        {{ $editor->note(true, 'Voorbeeld: hier staan de naam en de plek van wie zich net heeft ingeschreven.') }}@if ($ticket !== null)
            <dl class="confirmation__details">
                <div class="confirmation__field">
                    <dt class="confirmation__label">Naam</dt>
                    <dd class="confirmation__value">{{ $ticket['name'] }}</dd>
                </div>
                <div class="confirmation__field">
                    <dt class="confirmation__label">Plek</dt>
                    <dd class="confirmation__value confirmation__value--place">{{ $ticket['classroom'] ?? 'Bezoeker' }}</dd>
                </div>
            </dl>
        @endif
        <x-editor.copy :editor="$editor" name="body" :text="$block->body" :event="$event" />
        <div class="confirmation__actions">
            {{-- In the editor the button does not leave the page. --}}
            <x-button :href="$editor->on ? null : route('home')" type="button" variant="secondary"><x-editor.label :editor="$editor" :block="$block" :event="$event" /></x-button>
        </div>
    </div>
</section>
