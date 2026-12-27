{{-- The games of the edition; they are chosen in the panel, not in the block. --}}
@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkup::from($data, $event);
@endphp
@if ($data['games']->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-section public-games">
        <div class="public-section__inner">
            <h2 class="public-section__title"{{ $editor->field('title', hint: 'Competities') }}>{{ $editor->text($block->title, 'Competities') }}</h2>
            <x-editor.rich :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-text--lead" />
            <div class="public-games__grid">
                @foreach ($data['games'] as $game)
                    <x-public.game-card :href="route('competitions.create')" :title="$game->title" :image="$game->image_path" />
                @endforeach
            </div>
        </div>
    </section>
@elseif ($editor->on)
    <x-editor.empty :editor="$editor" :block="$block" :event="$event" fallback="Competities" note="Bij deze editie zijn nog geen games aangevinkt." />
@endif
