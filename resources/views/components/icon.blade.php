@props(['name', 'label' => null])
@php
    $drawing = $attributes->class(['icon'])->merge([
        'width' => '1.25em',
        'height' => '1.25em',
        'focusable' => 'false',
        ...(filled($label) ? ['role' => 'img', 'aria-label' => $label] : ['aria-hidden' => 'true']),
    ]);

    // Echoed from here, and without the line breaks of the file: an icon adds no text to a button or link.
    echo \Illuminate\Support\Str::replaceFirst('<svg', '<svg '.$drawing, preg_replace('/>\s+</', '><', svg('lucide-'.$name)->contents()));
@endphp
