@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    // The editor also shows items that are still empty.
    $items = $block->items->filter(fn ($item) => $editor->on || filled($item->title) || filled($item->body));
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
    $level = filled($title) ? 'h3' : 'h2';
@endphp
@if ($editor->on || $items->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-section public-steps">
        <div class="public-section__inner">
            @if ($editor->on || filled($title))
                <h2 class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</h2>
            @endif
            <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-text--lead" />
            {{ $editor->note($items->isEmpty(), 'Nog geen stappen. Voeg ze toe in de zijbalk.') }}<ol class="public-steps__list">
                @foreach ($items as $item)
                    <li{{ $editor->item($item) }} @class(['public-steps__item', 'public-steps__item--pictured' => $item->icon !== null])>
                        @if ($item->icon?->symbol())
                            <x-icon :name="$item->icon->symbol()" class="public-steps__picture public-steps__picture--line" />
                        @elseif ($item->icon !== null)
                            <img class="public-steps__picture" src="{{ asset($item->icon->path()) }}" width="104" height="88" loading="lazy" alt="">
                        @endif
                        <{{ $level }} class="public-steps__title"{{ $editor->itemField($item, 'title') }}>{{ $editor->text($item->title) }}</{{ $level }}>
                        <x-editor.rich :editor="$editor" :name="$editor->path($item, 'body')" :text="$item->body" :event="$event" class="public-steps__text" />
                    </li>
                @endforeach
            </ol>
        </div>
    </section>
@endif
