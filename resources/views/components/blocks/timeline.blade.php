@props(['block', 'event', 'data', 'page' => 'about', 'heading' => 'h2', 'reverse' => false])
@php($title = \App\Support\EditionText::plain($block->title, $event))
@if ($data['timelineItems']->isNotEmpty())
    <section class="public-section">
        <div class="public-section__inner">
            <h2 class="public-section__title">{{ filled($title) ? $title : 'Tijdlijn' }}</h2>
            <x-public.rich-text :text="$block->body" :event="$event" class="public-text--lead" />
            <x-public.timeline :items="$data['timelineItems']" class="public-timeline--spaced" />
        </div>
    </section>
@endif
