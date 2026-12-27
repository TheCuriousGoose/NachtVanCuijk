@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $rooms = $data['classrooms']->map(fn ($room) => [
        'number' => $room->number,
        'capacity' => $room->capacity,
        'free' => max(0, $room->capacity - $room->signups_count),
    ]);
    $free = $rooms->sum('free');
    $title = \App\Support\Content\EventPlaceholders::plain($block->title, $event);
@endphp
@if ($free > 0)
    <section{{ $editor->block($block) }} class="public-section public-places">
        <div class="public-section__inner public-places__inner">
            <div class="public-places__intro">
                <h2 class="public-section__title"{{ $editor->field('title', hint: 'Er is nog plek') }}>{{ $editor->text($block->title, 'Er is nog plek') }}</h2>
                <x-editor.rich-text :editor="$editor" name="body" :text="$block->body" :event="$event" />
                <p class="public-places__summary">Nog {{ $free }} van de {{ $rooms->sum('capacity') }} plekken vrij, verdeeld over {{ $rooms->count() }} {{ $rooms->count() === 1 ? 'lokaal' : 'lokalen' }}.</p>
                <x-editor.action :editor="$editor" name="button_label" :label="$block->button_label" :url="$block->button_url" :event="$event" :button="true" class="public-places__action" />
            </div>
            <ul class="public-places__list">
                @foreach ($rooms as $room)
                    <li @class(['public-places__item', 'public-places__item--full' => $room['free'] === 0])>
                        <span class="public-places__line">
                            <b class="public-places__number">{{ $room['number'] }}</b>
                            <span class="public-places__free">{{ $room['free'] === 0 ? 'vol' : $room['free'].' vrij' }}</span>
                        </span>
                        <span class="public-places__bar" aria-hidden="true"><span class="public-places__fill" style="--place-taken: {{ $room['capacity'] > 0 ? round(($room['capacity'] - $room['free']) / $room['capacity'] * 100) : 100 }}%"></span></span>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@elseif ($editor->on)
    <x-editor.empty-block :editor="$editor" :block="$block" :event="$event" fallback="Er is nog plek" :note="$event?->signups_open ? 'Er zijn geen vrije plekken, dus dit blok staat nu niet op de website.' : 'Alleen zichtbaar als de inschrijving open is.'" />
@endif
