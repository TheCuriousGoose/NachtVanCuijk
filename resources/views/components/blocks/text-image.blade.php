{{-- Words beside a photo. A very wide image is taken to be a logo and stands above the title instead. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $image = $block->image();
    $logo = $image !== null && $image->width > 2.5 * $image->height;
    $photo = $logo ? null : $image;
    $title = \App\Support\EditionText::plain($block->title, $event);
@endphp
@if (filled($title) || filled($block->body) || $image !== null)
    <section @class(['public-story', 'public-story--plain' => $photo === null, 'public-story--reverse' => $reverse && $photo !== null])>
        <x-public.image :image="$photo" class="public-story__image" sizes="(min-width: 52em) 60vw, 100vw" />
        <div class="public-story__inner">
            <div class="public-story__text">
                @if ($logo)
                    <x-public.image :image="$image" class="public-story__logo" sizes="20rem" />
                @endif
                @if (filled($title))
                    <{{ $heading }} class="public-section__title">{{ $title }}</{{ $heading }}>
                @endif
                <x-public.rich-text :text="$block->body" :event="$event" />
                <x-public.action :label="$block->button_label" :url="$block->button_url" :event="$event" class="public-story__link" />
            </div>
        </div>
    </section>
@endif
