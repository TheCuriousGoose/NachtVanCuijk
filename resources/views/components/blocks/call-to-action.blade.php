{{-- Only while the signups are open. From 50 signups on, the item's title and text take over. --}}
@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $busy = $data['signupCount'] >= 50 ? $block->items->first() : null;
    $title = \App\Support\EditionText::plain(filled($busy?->title) ? $busy->title : $block->title, $event);
    $body = filled($busy?->body) ? $busy->body : $block->body;
    $image = $block->image();
@endphp
@if ($event?->signups_open && (filled($title) || filled($body)))
    <section @class(['public-cta', 'public-cta--plain' => $image === null])>
        <x-public.image :image="$image" class="public-cta__image" />
        @if (filled($title))
            <h2 class="public-cta__title public-worn">{{ $title }}</h2>
        @endif
        <x-public.rich-text :text="$body" :event="$event" class="public-cta__text" />
        <x-public.action :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" class="public-cta__action" />
    </section>
@endif
