{{-- Pass the items oldest first. Renders nothing when there are none. --}}
@props(['items'])
@if (count($items) > 0)
    <ol {{ $attributes->class(['public-timeline']) }}>
        @foreach ($items as $item)
            @php
                $date = \Illuminate\Support\Carbon::parse($item->happened_on)->locale('nl');
            @endphp
            <li class="public-timeline__item">
                <time class="public-timeline__date" datetime="{{ $date->format('Y-m-d') }}">{{ $date->translatedFormat('j F Y') }}</time>
                <div class="public-timeline__content">
                    <h3 class="public-timeline__title">{{ $item->title }}</h3>
                    @if (filled($item->description))
                        <p class="public-timeline__text">{{ $item->description }}</p>
                    @endif
                </div>
                @if (filled($item->image_path))
                    <img class="public-timeline__image" src="{{ asset($item->image_path) }}" width="400" height="280" loading="lazy" alt="">
                @endif
            </li>
        @endforeach
    </ol>
@endif
