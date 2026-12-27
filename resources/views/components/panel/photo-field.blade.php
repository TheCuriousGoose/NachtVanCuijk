{{--
    A photo of a block or item: how it is cut off, a new file, the part that stays in sight and the
    description. "prefix" is empty for the block itself and "items[0]" for an item.
--}}
@props(['prefix' => '', 'image' => null, 'alt' => null, 'focus' => null, 'removable' => true, 'logos' => false])
@php
    $field = fn (string $name): string => $prefix === '' ? $name : "{$prefix}[{$name}]";
    $key = fn (string $name): string => trim(str_replace(['[', ']'], ['.', ''], $field($name)), '.');
    $id = fn (string $name): string => str_replace('.', '-', $key($name));
    $chosen = old($key('image_focus'), $focus?->value ?? 'center');
    // The same rule as the website: a very wide image in a column is a logo and is shown whole.
    $isLogo = $logos && $image !== null && $image->width > 2.5 * $image->height;
@endphp
<div {{ $attributes->class(['panel-photo']) }}>
    @if ($isLogo)
        <img class="panel-photo__logo" src="{{ $image->src }}" srcset="{{ $image->srcset }}" sizes="16rem" width="{{ $image->width }}" height="{{ $image->height }}" alt="Huidig logo">
    @elseif ($image)
        {{-- Two shapes the website uses, so that the effect of the focus point shows. --}}
        <div class="panel-photo__crops">
            <span class="panel-photo__crop panel-photo__crop--wide">
                <img class="panel-photo__shot" src="{{ $image->src }}" srcset="{{ $image->srcset }}" sizes="16rem" width="{{ $image->width }}" height="{{ $image->height }}" alt="Zo wordt de foto breed uitgesneden">
            </span>
            <span class="panel-photo__crop panel-photo__crop--tall">
                <img class="panel-photo__shot" src="{{ $image->src }}" srcset="{{ $image->srcset }}" sizes="8rem" width="{{ $image->width }}" height="{{ $image->height }}" alt="Zo wordt de foto op een telefoon uitgesneden">
            </span>
        </div>
    @endif

    <x-form.field :name="$field('image')" :label="$image ? 'Andere foto kiezen' : 'Foto kiezen'">
        <x-form.image />
    </x-form.field>

    @if ($image && ! $isLogo)
        <fieldset class="panel-photo__focus">
            <legend class="panel-photo__legend">Welk deel moet in beeld blijven?</legend>
            <div class="panel-photo__grid">
                @foreach (\App\Enums\ImageFocus::cases() as $point)
                    <label class="panel-photo__point" title="{{ $point->label() }}">
                        <input class="panel-photo__radio" type="radio" name="{{ $field('image_focus') }}" value="{{ $point->value }}" @checked($chosen === $point->value)>
                        <span class="panel-photo__label">{{ $point->label() }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endif

    <x-form.field :name="$field('image_alt')" label="Wat staat er op de foto?" hint="Voor wie de foto niet kan zien, wordt deze zin voorgelezen. Bijvoorbeeld: Twee gamers lachen achter hun scherm.">
        <x-form.input :value="$alt" maxlength="255" />
    </x-form.field>

    @if ($image && $removable)
        <x-form.checkbox :name="$field('remove_image')" label="Foto weghalen" />
    @endif
</div>
