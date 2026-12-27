{{-- Topics side by side. A very wide image is a logo and stands for the heading; others are photos. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $title = \App\Support\EditionText::plain($block->title, $event);
    $level = filled($title) ? 'h3' : 'h2';
    $columns = $block->items->map(function ($item) use ($event) {
        $image = $item->image();

        return [
            'item' => $item,
            'title' => \App\Support\EditionText::plain($item->title, $event),
            'image' => $image,
            'logo' => $image !== null && $image->width > 2.5 * $image->height,
        ];
    })->filter(fn (array $column) => filled($column['title']) || filled($column['item']->body) || $column['image'] !== null);
@endphp
@if ($columns->isNotEmpty())
    <section class="public-section public-columns">
        <div class="public-section__inner">
            @if (filled($title))
                <h2 class="public-section__title public-columns__title">{{ $title }}</h2>
            @endif
            <div class="public-columns__list">
                @foreach ($columns as $column)
                    <div class="public-columns__item">
                        @if ($column['image'] !== null && ! $column['logo'])
                            <x-public.image :image="$column['image']" class="public-columns__photo" sizes="(min-width: 52em) 36rem, 100vw" />
                        @endif
                        @if ($column['logo'])
                            <{{ $level }} class="public-columns__head">
                                <img class="public-columns__logo" src="{{ $column['image']->src }}" width="{{ $column['image']->width }}" height="{{ $column['image']->height }}" loading="lazy" alt="{{ $column['image']->alt ?: $column['title'] }}">
                            </{{ $level }}>
                        @elseif (filled($column['title']))
                            <{{ $level }} class="public-columns__head public-columns__heading">{{ $column['title'] }}</{{ $level }}>
                        @endif
                        <x-public.rich-text :text="$column['item']->body" :event="$event" />
                        <x-public.action :label="$column['item']->link_label" :url="$column['item']->link_url" :event="$event" class="public-columns__link" />
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
