{{-- The large photo with the title. On home the words stand beside the photo and carry the date. --}}
@props(['block', 'event', 'data', 'page', 'heading' => 'h1', 'reverse' => false])
@php
    $home = $page === 'home';
    $image = $block->image();
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
    $closed = $event && ! $event->signups_open && $block->button_url === route('signup.create', absolute: false);
    $days = $data['daysLeft'];
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
@endphp
<div{{ $editor->block($block) }} @class(['public-hero', 'public-hero--page' => ! $home, 'public-hero--plain' => $image === null, 'public-hero--overlay' => $image !== null])>
    <x-editor.image :editor="$editor" name="image" :image="$image" class="public-hero__image" loading="eager" fetchpriority="high"
        :sizes="$home ? '(min-width: 52em) 80vw, 42rem' : '(min-width: 52em) 100vw, 42rem'" />
    <div class="public-hero__content">
        <{{ $heading }} class="public-hero__title public-worn"{{ $editor->field('title', hint: 'Nacht van Cuijk') }}>{{ $editor->text($block->title, 'Nacht van Cuijk') }}</{{ $heading }}>
        <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-hero__text" />
        @if ($home)
            <p class="public-hero__meta">{{ $event ? $event->formatted_date.', aanvang vanaf '.$event->formatted_time : 'Datum volgt' }}</p>
        @endif
        <div class="public-hero__actions">
            @if ($closed)
                <x-button :href="route('signup.create')" variant="large secondary">Inschrijving gesloten</x-button>
            @else
                <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" />
            @endif
            @if ($home && $days !== null && $days >= 0)
                <span class="public-hero__note">{{ $days === 0 ? 'Vandaag' : 'Nog '.$days.' '.($days === 1 ? 'dag' : 'dagen') }}</span>
            @endif
        </div>
    </div>
</div>
