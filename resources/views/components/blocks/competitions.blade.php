{{-- The games of the edition; they are chosen in the panel, not in the block. --}}
@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php($title = \App\Support\EditionText::plain($block->title, $event))
@if ($data['games']->isNotEmpty())
    <section class="public-section public-games">
        <div class="public-section__inner">
            <h2 class="public-section__title">{{ filled($title) ? $title : 'Competities' }}</h2>
            <x-public.rich-text :text="$block->body" :event="$event" class="public-text--lead" />
            <div class="public-games__grid">
                @foreach ($data['games'] as $game)
                    <x-public.game-card :href="route('competitions.create')" :title="$game->title" :image="$game->image_path" />
                @endforeach
            </div>
        </div>
    </section>
@endif
