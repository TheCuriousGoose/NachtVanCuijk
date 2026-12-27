@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $items = $block->items->filter(fn ($item) => filled($item->title) || filled($item->body));
    $title = \App\Support\EditionText::plain($block->title, $event);
    $level = filled($title) ? 'h3' : 'h2';
@endphp
@if ($items->isNotEmpty())
    <section class="public-section public-steps">
        <div class="public-section__inner">
            @if (filled($title))
                <h2 class="public-section__title">{{ $title }}</h2>
            @endif
            <x-public.rich-text :text="$block->body" :event="$event" class="public-text--lead" />
            <ol class="public-steps__list">
                @foreach ($items as $item)
                    <li @class(['public-steps__item', 'public-steps__item--pictured' => $item->icon !== null])>
                        @if ($item->icon !== null)
                            <img class="public-steps__picture" src="{{ asset($item->icon->path()) }}" width="104" height="88" loading="lazy" alt="">
                        @endif
                        <{{ $level }} class="public-steps__title">{{ \App\Support\EditionText::plain($item->title, $event) }}</{{ $level }}>
                        <x-public.rich-text :text="$item->body" :event="$event" class="public-steps__text" />
                    </li>
                @endforeach
            </ol>
        </div>
    </section>
@endif
