<x-layouts.public title="Uitschrijven">
    @push('head')
        <meta name="robots" content="noindex, nofollow">
    @endpush
    <section class="public-section public-section--page">
        <div class="public-section__inner public-section__inner--narrow">
            @if ($wiped ?? false)
                <h1 class="public-section__title">Je gegevens zijn al verwijderd</h1>
                <p>Bij deze link is geen e-mailadres meer bekend, dus er valt niets meer uit te schrijven.</p>
                <p>
                    Krijg je toch nog mails van ons?
                    @if ($contactUrl !== null)
                        Laat het weten via de <a href="{{ $contactUrl }}">contactpagina</a>.
                    @elseif ($site->publicEmail() !== null)
                        Mail dan naar <a href="mailto:{{ $site->publicEmail() }}">{{ $site->publicEmail() }}</a>.
                    @else
                        Laat het de organisatie weten.
                    @endif
                </p>
                <x-button :href="route('home')" variant="secondary">Terug naar home</x-button>
            @elseif ($done)
                <h1 class="public-section__title">Je bent uitgeschreven</h1>
                <p>Je krijgt geen mailings meer van de {{ $site->organisationName() }}. De bevestiging van een inschrijving krijg je nog wel.</p>
                <x-button :href="route('home')" variant="secondary">Terug naar home</x-button>
            @else
                <h1 class="public-section__title">Uitschrijven</h1>
                <p>Wil je geen mailings meer krijgen van de {{ $site->organisationName() }}?</p>
                <form method="post" action="{{ request()->getRequestUri() }}">
                    @csrf
                    <x-button>Uitschrijven</x-button>
                </form>
            @endif
        </div>
    </section>
</x-layouts.public>
