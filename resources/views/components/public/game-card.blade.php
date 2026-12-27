@props(['title', 'image', 'id' => null, 'checked' => false, 'href' => null])
@php
    $previous = old('games');
    $isChecked = $previous === null
        ? (bool) $checked
        : in_array((string) $id, array_map('strval', array_filter((array) $previous, 'is_scalar')), true);

    $picture = \App\Support\Images\PageImage::for($image);
    $sources = $picture !== null && str_contains($picture->srcset, ',')
        ? new \Illuminate\Support\HtmlString(' srcset="'.e($picture->srcset).'" sizes="(min-width: 52em) 18rem, 45vw"')
        : '';
@endphp
<div {{ $attributes->class(['public-game-card']) }}>
    @if ($href !== null)
        <a class="public-game-card__label" href="{{ $href }}">
            <span class="public-game-card__frame">
                <img class="public-game-card__image" src="{{ asset($image) }}"{{ $sources }} width="1280" height="720" loading="lazy" alt="">
            </span>
            <span class="public-game-card__title">{{ $title }}</span>
        </a>
    @else
        <input class="public-game-card__input" type="checkbox" id="game-{{ $id }}" name="games[]" value="{{ $id }}" @checked($isChecked)>
        <label class="public-game-card__label" for="game-{{ $id }}">
            <span class="public-game-card__frame">
                <img class="public-game-card__image" src="{{ asset($image) }}"{{ $sources }} width="1280" height="720" loading="lazy" alt="">
                <span class="public-game-card__chosen" aria-hidden="true">Gekozen</span>
            </span>
            <span class="public-game-card__title"><span class="public-game-card__check" aria-hidden="true"></span>{{ $title }}</span>
        </label>
    @endif
</div>
