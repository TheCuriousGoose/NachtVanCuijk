@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
@endphp
@if ($data['sponsors']->isNotEmpty())
    <section{{ $editor->block($block) }} class="public-sponsors">
        <div class="public-sponsors__panel">
            <h2 class="public-sponsors__title"{{ $editor->field('title', hint: 'Sponsoren') }}>{{ $editor->text($block->title, 'Sponsoren') }}</h2>
            <x-editor.rich-text :editor="$editor" name="body" :text="$block->body" :event="$event" class="public-sponsors__text" />
            <div class="public-sponsors__list">
                @foreach ($data['sponsors'] as $sponsor)
                    <x-public.sponsor-card :name="$sponsor->name" :logo="$sponsor->logo_path" :url="$sponsor->website_url" />
                @endforeach
            </div>
        </div>
    </section>
@elseif ($editor->on)
    <x-editor.empty-block :editor="$editor" :block="$block" :event="$event" fallback="Sponsoren" note="Er zijn nog geen sponsors." />
@endif
