@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $items = $block->items->filter(fn ($item) => filled($item->title) || filled($item->body));
    $title = \App\Support\EditionText::plain($block->title, $event);
@endphp
@if ($items->isNotEmpty())
    <section class="public-facts" aria-label="{{ filled($title) ? $title : 'De Nacht van Cuijk in het kort' }}">
        <ul class="public-facts__list">
            @foreach ($items as $item)
                <li class="public-facts__item">
                    <b class="public-facts__value">{{ \App\Support\EditionText::plain($item->title, $event) }}</b>
                    <span class="public-facts__label">{{ \App\Support\EditionText::plain($item->body, $event) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
