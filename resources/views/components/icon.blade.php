{{--
    One icon of the pack (Lucide), drawn inline by the server in the colour and size of the text.
    Next to visible text it is decoration; give a label only when the icon stands on its own.
    This is the only place that knows the pack.
--}}
@props(['name', 'label' => null])
@php
    $drawing = $attributes->class(['icon'])->merge([
        'width' => '1.25em',
        'height' => '1.25em',
        'focusable' => 'false',
        ...(filled($label) ? ['role' => 'img', 'aria-label' => $label] : ['aria-hidden' => 'true']),
    ]);
@endphp
{!! \Illuminate\Support\Str::replaceFirst('<svg', '<svg '.$drawing, svg('lucide-'.$name)->contents()) !!}
