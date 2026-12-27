{{-- The page in the frame of the visual editor: the public layout with the blocks already rendered. --}}
<x-layouts.public :title="$title" :event="$event" :overlay="$overlay">
    @push('head')
        @vite('resources/css/editor-canvas.css')
    @endpush
    @if (! $headed)
        <h1 class="visually-hidden">{{ $title ?? 'Nacht van Cuijk' }}</h1>
    @endif
    @foreach ($html as $block)
        {!! $block !!}
    @endforeach
</x-layouts.public>
