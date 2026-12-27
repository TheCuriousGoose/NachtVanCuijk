<x-layouts.public title="Competities">
    <section class="public-section public-section--page">
        <div class="public-section__inner">
            <header class="public-section__header">
                <h1 class="public-section__title">Competities</h1>
                <p class="public-section__intro">Dit zijn de competities die we deze editie van Nacht van Cuijk houden. Selecteer hieronder welke competities jij aan mee wilt doen</p>
            </header>

            <x-alert type="success" :message="session('success')" />
            <x-alert type="error" :message="session('error')" />

            @if (! $event)
                <x-alert>Aanmelden voor competities kan zodra de datum bekend is.</x-alert>
            @elseif ($games->isEmpty())
                <x-alert>Er zijn nog geen competities bekend.</x-alert>
            @else
                @php
                    $gamesError = $errors->first('games') ?: $errors->first('games.*');
                @endphp
                <form class="competitions__form" method="POST" action="{{ route('competitions.store') }}">
                    @csrf
                    <fieldset aria-label="Competities" @if ($gamesError) aria-describedby="games-error" @endif>
                        <div class="competitions__games">
                            @foreach ($games as $game)
                                <x-public.game-card :id="$game->id" :title="$game->title" :image="$game->image_path" />
                            @endforeach
                        </div>
                        @if ($gamesError)
                            <p class="competitions__error" id="games-error">{{ $gamesError }}</p>
                        @endif
                    </fieldset>
                    <div class="competitions__details">
                        <x-form.field name="email" label="Email" hint="Let op, Geen KW1C email adres invoeren!" required class="competitions__field">
                            <x-form.input type="email" autocomplete="email" maxlength="255" placeholder="Je Email hier..." />
                        </x-form.field>
                        <x-recaptcha />
                        <x-button variant="large">Inschrijven</x-button>
                    </div>
                </form>
            @endif
        </div>
    </section>
</x-layouts.public>
