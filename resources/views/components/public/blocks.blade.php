@props(['page', 'event', 'blocks', 'data', 'preview' => false, 'title' => null, 'description' => null])
@php
    $layout = \App\Support\Content\BlockLayout::of($blocks);
@endphp
<x-layouts.public :title="$title" :description="$description" :event="$event" :preview="$preview" :overlay="$layout['overlay']">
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
