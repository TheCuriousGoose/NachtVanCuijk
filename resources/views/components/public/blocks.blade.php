{{-- A page built from blocks: home, Over ons, Make-A-Wish and Contact. Each block type has its own component. --}}
@props(['page', 'event', 'blocks', 'data', 'preview' => false, 'title' => null])
@php
    $first = $blocks->first();
    $hero = $first?->type === \App\Enums\BlockType::Hero;
    // Several photo stories switch sides.
    $stories = 0;
    // The page needs one main heading: the hero's title, else that of a first text block.
    $headed = $hero || (in_array($first?->type, [\App\Enums\BlockType::TextImage, \App\Enums\BlockType::ContactForm], true) && filled($first->title));
@endphp
<x-layouts.public :title="$title" :event="$event" :preview="$preview" :overlay="$hero && $first->image() !== null">
    @if (! $headed)
        <h1 class="visually-hidden">{{ $title ?? 'Nacht van Cuijk' }}</h1>
    @endif
    @foreach ($blocks as $block)
        @php
            $reverse = false;

            if ($block->type === \App\Enums\BlockType::TextImage && $block->image_path !== null) {
                $reverse = $stories % 2 === 1;
                $stories++;
            }
        @endphp
        <x-dynamic-component :component="'blocks.'.$block->type->value" :block="$block" :event="$event" :data="$data + ['preview' => $preview]"
            :page="$page" :heading="$loop->first && $headed ? 'h1' : 'h2'" :reverse="$reverse" />
    @endforeach
</x-layouts.public>
