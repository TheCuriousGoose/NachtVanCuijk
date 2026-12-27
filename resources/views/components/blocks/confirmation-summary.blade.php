@props(['block', 'event', 'data' => [], 'page' => 'confirmation', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $preview = $data['preview'] ?? false;
    $example = $editor->on || $preview;
    $signup = $example
        ? ['name' => 'Sam Voorbeeld', 'classroom' => '1.19C', 'email' => 'sam@voorbeeld.nl', 'snack_car' => true, 'mailed' => true]
        : ($data['ticket'] ?? null);
    $title = \App\Support\Content\EventPlaceholders::plain($block->title, $event);
    $link = fn (string $url): ?string => $example ? null : $url;
    $price = (float) ($event?->snack_car_price ?? 0);
    $competitions = $event?->is_active && $event->competitionGames()->exists();
@endphp
<section{{ $editor->block($block) }} class="public-section public-section--page">
    <div class="public-section__inner public-section__inner--narrow confirmation">
        @if ($editor->on || filled($title))
            <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
        @endif
        @if ($event)
            <p class="confirmation__when">We zien je graag op {{ $event->formatted_date }} vanaf {{ $event->formatted_time }}</p>
        @endif
        {{ $editor->note(true, 'Voorbeeld: hier staan de gegevens van wie zich net heeft ingeschreven.') }}@if ($signup !== null)
            <dl class="confirmation__details">
                <div class="confirmation__field">
                    <dt class="confirmation__label">Naam</dt>
                    <dd class="confirmation__value">{{ $signup['name'] }}</dd>
                </div>
                <div class="confirmation__field">
                    <dt class="confirmation__label">Plek</dt>
                    <dd class="confirmation__value confirmation__value--place">{{ $signup['classroom'] ?? 'Bezoeker' }}</dd>
                </div>
                @if (isset($signup['snack_car']))
                    <div class="confirmation__field">
                        <dt class="confirmation__label">Frietkar</dt>
                        <dd class="confirmation__value confirmation__value--small">
                            @if (! $signup['snack_car'])
                                Nee
                            @elseif ($price > 0)
                                Ja, neem € {{ number_format($price, 2, ',', '.') }} contant mee
                            @else
                                Ja
                            @endif
                        </dd>
                    </div>
                @endif
                @if (filled($signup['email'] ?? null))
                    <div class="confirmation__field">
                        <dt class="confirmation__label">E-mailadres</dt>
                        <dd class="confirmation__value confirmation__value--small">{{ $signup['email'] }}</dd>
                    </div>
                @endif
            </dl>
            @if (! ($signup['mailed'] ?? true))
                <p class="confirmation__warning">De bevestigingsmail kon niet worden verstuurd. Je inschrijving is wel opgeslagen.</p>
            @endif
        @endif
        <x-editor.block-text :editor="$editor" name="body" :text="$block->body" :event="$event" />
        <div class="confirmation__actions">
            @if ($event && $signup !== null)
                @if ($competitions)
                    <x-button :href="$link(route('competitions.create'))" type="button" variant="large">Aanmelden voor competities</x-button>
                @endif
                <ul class="confirmation__links">
                    @if ($event->is_active)
                        <li><a class="public-section__link" @if (! $example) href="{{ route('calendar', $event) }}" @endif>Zet in je agenda</a></li>
                    @endif
                    <li><a class="public-section__link" @if (! $example) href="{{ \App\Support\Events\EventDirectionsUrlBuilder::build($event) }}" target="_blank" rel="noopener noreferrer" @endif>Route naar de locatie</a></li>
                </ul>
            @endif
            <x-button :href="$editor->on ? null : route('home')" type="button" variant="secondary"><x-editor.button-label :editor="$editor" :block="$block" :event="$event" /></x-button>
        </div>
    </div>
</section>
