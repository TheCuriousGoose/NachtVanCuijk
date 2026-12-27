{{-- A share of a maximum. Decoration only: the page always shows the same figure as text next to it. --}}
@props(['value', 'max', 'tone' => null])
@php
    $share = $max > 0 ? min(1, $value / $max) : ($value > 0 ? 1 : 0);
@endphp
<span {{ $attributes->class(['panel-meter', 'panel-meter--'.$tone => $tone]) }} aria-hidden="true">
    <span class="panel-meter__fill" style="--share: {{ round($share, 4) }}"></span>
</span>
