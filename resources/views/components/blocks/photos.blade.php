{{-- The first photo is wide and fades into the page, the others follow in pairs. Two photos are simply a pair. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
    // Items whose photo is missing are left out; the editor offers a place to put one.
    $photos = $block->items->map(fn ($item) => ['item' => $item, 'image' => $item->image(), 'caption' => \App\Support\Content\EditionText::plain($item->title, $event)])
        ->filter(fn (array $photo) => $editor->on || $photo['image'] !== null)->values();
    $title = \App\Support\Content\EditionText::plain($block->title, $event);
    $lead = $photos->count() === 2 ? null : $photos->first();
    $rest = $lead === null ? $photos : $photos->skip(1);
@endphp
@if ($editor->on || $photos->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-photos">
        @if ($editor->on || filled($title))
            <h2 class="public-section__title public-photos__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</h2>
        @endif
        {{ $editor->note($photos->isEmpty(), "Nog geen foto's. Voeg ze toe in de zijbalk.") }}@if ($lead !== null)
            <figure{{ $editor->item($lead['item']) }} class="public-photos__figure public-photos__lead">
                <x-editor.image :editor="$editor" :name="$editor->path($lead['item'], 'image')" :image="$lead['image']" class="public-photos__image" sizes="100vw" />
                @if ($editor->on || filled($lead['caption']))
                    <figcaption class="public-photos__caption"{{ $editor->itemField($lead['item'], 'title', 'Bijschrift') }}>{{ $editor->text($lead['item']->title) }}</figcaption>
                @endif
            </figure>
        @endif
        @if ($rest->isNotEmpty())
            <div @class(['public-photos__grid', 'public-photos__grid--alone' => $lead === null])>
                @foreach ($rest as $photo)
                    <figure{{ $editor->item($photo['item']) }} class="public-photos__figure">
                        <x-editor.image :editor="$editor" :name="$editor->path($photo['item'], 'image')" :image="$photo['image']" class="public-photos__image" sizes="(min-width: 52em) 44rem, 60vw" />
                        @if ($editor->on || filled($photo['caption']))
                            <figcaption class="public-photos__caption"{{ $editor->itemField($photo['item'], 'title', 'Bijschrift') }}>{{ $editor->text($photo['item']->title) }}</figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>
        @endif
    </section>
@endif
