{{-- The first photo is wide and fades into the page, the others follow in pairs. Two photos are simply a pair. --}}
@props(['block', 'event', 'data' => [], 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    // Items whose photo is missing are left out.
    $photos = $block->items->map(fn ($item) => ['image' => $item->image(), 'caption' => \App\Support\EditionText::plain($item->title, $event)])
        ->filter(fn (array $photo) => $photo['image'] !== null)->values();
    $title = \App\Support\EditionText::plain($block->title, $event);
    $lead = $photos->count() === 2 ? null : $photos->first();
    $rest = $lead === null ? $photos : $photos->skip(1);
@endphp
@if ($photos->isNotEmpty())
    <section class="public-photos">
        @if (filled($title))
            <h2 class="public-section__title public-photos__title">{{ $title }}</h2>
        @endif
        @if ($lead !== null)
            <figure class="public-photos__figure public-photos__lead">
                <x-public.image :image="$lead['image']" class="public-photos__image" sizes="100vw" />
                @if (filled($lead['caption']))
                    <figcaption class="public-photos__caption">{{ $lead['caption'] }}</figcaption>
                @endif
            </figure>
        @endif
        @if ($rest->isNotEmpty())
            <div @class(['public-photos__grid', 'public-photos__grid--alone' => $lead === null])>
                @foreach ($rest as $photo)
                    <figure class="public-photos__figure">
                        <x-public.image :image="$photo['image']" class="public-photos__image" sizes="(min-width: 52em) 44rem, 60vw" />
                        @if (filled($photo['caption']))
                            <figcaption class="public-photos__caption">{{ $photo['caption'] }}</figcaption>
                        @endif
                    </figure>
                @endforeach
            </div>
        @endif
    </section>
@endif
