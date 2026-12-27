@props(['type' => 'submit', 'href' => null, 'variant' => null])
@php
    // "secondary small" becomes button--secondary button--small.
    $classes = ['button', ...array_map(fn (string $name) => 'button--'.$name, preg_split('/\s+/', (string) $variant, -1, PREG_SPLIT_NO_EMPTY))];
@endphp
@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes)->merge($attributes->get('target') === '_blank' ? ['rel' => 'noopener noreferrer'] : []) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
