@props(['block', 'event', 'data', 'page' => 'home', 'heading' => 'h2', 'reverse' => false])
@php($title = \App\Support\EditionText::plain($block->title, $event))
@if ($data['sponsors']->isNotEmpty())
    <section class="public-sponsors">
        <div class="public-sponsors__panel">
            <h2 class="public-sponsors__title">{{ filled($title) ? $title : 'Sponsoren' }}</h2>
            <x-public.rich-text :text="$block->body" :event="$event" class="public-sponsors__text" />
            <div class="public-sponsors__list">
                @foreach ($data['sponsors'] as $sponsor)
                    <x-public.sponsor-card :name="$sponsor->name" :logo="$sponsor->logo_path" :url="$sponsor->website_url" />
                @endforeach
            </div>
        </div>
    </section>
@endif
