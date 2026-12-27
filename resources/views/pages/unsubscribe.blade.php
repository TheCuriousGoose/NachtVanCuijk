<x-layouts.public title="Uitschrijven">
    @push('head')
        <meta name="robots" content="noindex, nofollow">
    @endpush
    <section class="public-section public-section--page">
        <div class="public-section__inner public-section__inner--narrow">
            @if ($done)
                <h1 class="public-section__title">Je bent uitgeschreven</h1>
                <p>Je krijgt geen mailings meer van de {{ app(\App\Services\Settings\SiteSettings::class)->organisationName() }}. De bevestiging van een inschrijving krijg je nog wel.</p>
                <x-button :href="route('home')" variant="secondary">Terug naar home</x-button>
            @else
                <h1 class="public-section__title">Uitschrijven</h1>
                <p>Wil je geen mailings meer krijgen van de {{ app(\App\Services\Settings\SiteSettings::class)->organisationName() }}?</p>
                <form method="post" action="{{ request()->getRequestUri() }}">
                    @csrf
                    <x-button>Uitschrijven</x-button>
                </form>
            @endif
        </div>
    </section>
</x-layouts.public>
