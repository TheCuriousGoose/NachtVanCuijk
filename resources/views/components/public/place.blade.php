{{-- A classroom to choose, one line. A native radio, so keyboard and screen readers work without scripts. --}}
@props(['id', 'number', 'capacity', 'taken' => 0, 'checked' => false, 'invalid' => false, 'name' => 'classroom_id'])
@php
    $capacity = max(0, (int) $capacity);
    $taken = min(max(0, (int) $taken), $capacity);
    $free = $capacity - $taken;
@endphp
<label {{ $attributes->class(['public-place']) }} for="{{ $name }}-{{ $id }}">
    <input class="public-place__input" type="radio" id="{{ $name }}-{{ $id }}" name="{{ $name }}" value="{{ $id }}" data-place="{{ $number }}"
        @checked($checked && $free > 0) @disabled($free === 0) @if ($invalid) aria-invalid="true" @endif>
    <span class="public-place__number">{{ $number }}</span>
    <span class="public-place__bar" aria-hidden="true"><span class="public-place__fill" style="--place-taken: {{ $capacity > 0 ? round($taken / $capacity * 100) : 100 }}%"></span></span>
    <span class="public-place__free">{{ $free === 0 ? 'vol' : $free.' vrij' }}</span>
</label>
