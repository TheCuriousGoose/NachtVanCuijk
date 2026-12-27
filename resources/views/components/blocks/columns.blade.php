{{-- Topics side by side. A very wide image is a logo and stands for the heading; others are photos. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
    $level = filled($title) ? 'h3' : 'h2';
    $columns = $block->items->map(function ($item) use ($event) {
        $image = $item->image();

        return [
            'item' => $item,
            'title' => \App\Support\Content\EditionText::plain($item->title, $event),
            'image' => $image,
            'logo' => $image !== null && $image->width > 2.5 * $image->height,
        ];
    })->filter(fn (array $column) => $editor->on || filled($column['title']) || filled($column['item']->body) || $column['image'] !== null);
@endphp
@if ($editor->on || $columns->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-section public-columns">
        <div class="public-section__inner">
            @if ($editor->on || filled($title))
                <h2 class="public-section__title public-columns__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</h2>
            @endif
            {{ $editor->note($columns->isEmpty(), 'Nog geen kolommen. Voeg ze toe in de zijbalk.') }}<div class="public-columns__list">
                @foreach ($columns as $column)
                    <div{{ $editor->item($column['item']) }} class="public-columns__item">
                        @if (($editor->on || $column['image'] !== null) && ! $column['logo'])
                            <x-editor.image :editor="$editor" :name="$editor->path($column['item'], 'image')" :image="$column['image']" class="public-columns__photo" sizes="(min-width: 52em) 36rem, 100vw" />
                        @endif
                        @if ($column['logo'])
                            <{{ $level }} class="public-columns__head">
                                <img{{ $editor->photo($editor->path($column['item'], 'image')) }} class="public-columns__logo" src="{{ $column['image']->src }}" width="{{ $column['image']->width }}" height="{{ $column['image']->height }}" loading="lazy" alt="{{ $column['image']->alt ?: $column['title'] }}">
                            </{{ $level }}>
                        @elseif ($editor->on || filled($column['title']))
                            <{{ $level }} class="public-columns__head public-columns__heading"{{ $editor->itemField($column['item'], 'title') }}>{{ $editor->text($column['item']->title) }}</{{ $level }}>
                        @endif
                        <x-editor.rich :editor="$editor" :name="$editor->path($column['item'], 'body')" :text="$column['item']->body" :event="$event" />
                        <x-editor.action :editor="$editor" :name="$editor->path($column['item'], 'link_label')" :label="$column['item']->link_label" :url="$column['item']->link_url" :event="$event" class="public-columns__link" />
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endif
