@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    // The editor also shows items that are still empty.
    $items = $block->items->filter(fn ($item) => $editor->on || filled($item->title) || filled($item->body));
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
@endphp
@if ($editor->on || $items->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-facts" aria-label="{{ filled($title) ? $title : 'De Nacht van Cuijk in het kort' }}">
        {{ $editor->note($items->isEmpty(), 'Nog geen feiten. Voeg ze toe in de zijbalk.') }}<ul class="public-facts__list">
            @foreach ($items as $item)
                <li{{ $editor->item($item) }} class="public-facts__item">
                    <b class="public-facts__value"{{ $editor->itemField($item, 'title') }}>{{ $editor->text($item->title) }}</b>
                    <span class="public-facts__label"{{ $editor->itemField($item, 'body') }}>{{ $editor->text($item->body) }}</span>
                </li>
            @endforeach
        </ul>
    </section>
@endif
