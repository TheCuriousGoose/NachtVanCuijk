{{-- Free places per classroom. Only counts, never names. Nothing while closed or when every room is full. --}}
@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $rooms = $data['classrooms']->map(fn ($room) => [
        'number' => $room->number,
        'capacity' => $room->capacity,
        'free' => max(0, $room->capacity - $room->signups_count),
    ]);
    $free = $rooms->sum('free');
    $title = \App\Support\EditionText::plain($block->title, $event);
@endphp
@if ($free > 0)
    <section class="public-section public-rooms">
        <div class="public-section__inner public-rooms__inner">
            <div class="public-rooms__intro">
                <h2 class="public-section__title">{{ filled($title) ? $title : 'Er is nog plek' }}</h2>
                <x-public.rich-text :text="$block->body" :event="$event" />
                <p class="public-rooms__summary">Nog {{ $free }} van de {{ $rooms->sum('capacity') }} plekken vrij, verdeeld over {{ $rooms->count() }} {{ $rooms->count() === 1 ? 'lokaal' : 'lokalen' }}.</p>
                <x-public.action :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" class="public-rooms__action" />
            </div>
            <ul class="public-rooms__list">
                @foreach ($rooms as $room)
                    <li @class(['public-rooms__item', 'public-rooms__item--full' => $room['free'] === 0])>
                        <span class="public-rooms__line">
                            <b class="public-rooms__number">{{ $room['number'] }}</b>
                            <span class="public-rooms__free">{{ $room['free'] === 0 ? 'vol' : $room['free'].' vrij' }}</span>
                        </span>
                        <span class="public-rooms__bar" aria-hidden="true"><span class="public-rooms__fill" style="--place-taken: {{ $room['capacity'] > 0 ? round(($room['capacity'] - $room['free']) / $room['capacity'] * 100) : 100 }}%"></span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
