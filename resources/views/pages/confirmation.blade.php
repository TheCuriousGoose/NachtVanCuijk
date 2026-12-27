<x-layouts.public title="Bedankt">
    <section class="public-section public-section--page">
        <div class="public-section__inner public-section__inner--narrow confirmation">
            <h1 class="public-section__title">Bedankt voor het inschrijven!</h1>
            @if ($event)
                <p class="confirmation__when">We zien je graag op {{ $event->formatted_date }} vanaf {{ $event->formatted_time }}</p>
            @endif
            @if ($ticket !== null)
                <dl class="confirmation__details">
                    <div class="confirmation__field">
                        <dt class="confirmation__label">Naam</dt>
                        <dd class="confirmation__value">{{ $ticket['name'] }}</dd>
                    </div>
                    <div class="confirmation__field">
                        <dt class="confirmation__label">Plek</dt>
                        <dd class="confirmation__value confirmation__value--place">{{ $ticket['classroom'] ?? 'Bezoeker' }}</dd>
                    </div>
                </dl>
            @endif
            <p>De conformatie mail kan in spam terecht komen</p>
            <div class="confirmation__actions">
                <x-button :href="route('home')" variant="secondary">Terug naar home</x-button>
            </div>
        </div>
    </section>
</x-layouts.public>
