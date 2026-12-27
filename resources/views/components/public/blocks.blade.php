{{-- A page built from blocks: home, Over ons, Make-A-Wish and Contact. Each block type has its own component. --}}
@props(['page', 'event', 'blocks', 'data', 'preview' => false, 'title' => null])
@php
    $layout = \App\Support\BlockLayout::of($blocks);
@endphp
<x-layouts.public :title="$title" :event="$event" :preview="$preview" :overlay="$layout['overlay']">
    @if (! $layout['headed'])
        <h1 class="visually-hidden">{{ $title ?? 'Nacht van Cuijk' }}</h1>
    @endif
    @foreach ($blocks as $block)
        @php
            [$heading, $reverse] = $layout['blocks'][$loop->index];
        @endphp
        <x-dynamic-component :component="'blocks.'.$block->type->value" :block="$block" :event="$event" :data="$data + ['preview' => $preview]"
            :page="$page" :heading="$heading" :reverse="$reverse" />
    @endforeach
</x-layouts.public>
