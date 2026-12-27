@props(['tone' => 'neutral'])
<span {{ $attributes->class(['panel-badge', 'panel-badge--'.$tone]) }}>{{ $slot }}</span>
