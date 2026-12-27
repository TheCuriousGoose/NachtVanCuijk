<x-layouts.public title="Inschrijven">
    <section class="public-section public-section--page">
        <div class="public-section__inner public-section__inner--form">
            <h1 class="public-section__title">Inschrijven</h1>
            <p class="signup__when">{{ $event ? $event->formatted_date.' · aanvang vanaf '.$event->formatted_time : 'Datum volgt' }}</p>

            <x-alert type="error" :message="session('error')" />

            @if (! $event)
                <x-alert>Inschrijven kan zodra de datum bekend is.</x-alert>
                @elseif (! $event->signups_open)
                <x-alert>
                    De inschrijving voor deze editie is gesloten. Heb je je al ingeschreven? Dan kun je je nog
                    <a href="{{ route('competitions.create') }}">aanmelden voor de competities</a>.
                </x-alert>
                @else
                    @php
                        $allFull = $classrooms->every->isFull();
                        $chosen = old('classroom_id');
                        $chosen = is_scalar($chosen) ? (string) $chosen : '';
                        $placeError = $errors->first('classroom_id');
                    @endphp
                    <form class="signup__form" method="POST" action="{{ route('signup.store') }}">
                        @csrf

                        <fieldset class="signup__group">
                            <legend class="signup__legend">Je gegevens</legend>
                            <div class="signup__fields">
                                <x-form.field name="first_name" label="Voornaam" required>
                                    <x-form.input autocomplete="given-name" maxlength="255" placeholder="Je voornaam hier..." />
                                </x-form.field>
                                <x-form.field name="last_name" label="Achternaam" required>
                                    <x-form.input autocomplete="family-name" maxlength="255" placeholder="Je achternaam hier..." />
                                </x-form.field>
                                <x-form.field name="student_number" label="Leerlingnummer" hint="Indien je geen leerlingnummer hebt gebruik je postcode" required>
                                    <x-form.input maxlength="50" placeholder="Je leerlingnummer/postcode hier..." />
                                </x-form.field>
                                <x-form.field name="email" label="Email" hint="Let op, Geen KW1C email adres invoeren!" required>
                                    <x-form.input type="email" autocomplete="email" maxlength="255" placeholder="Je Email hier..." />
                                </x-form.field>
                            </div>
                        </fieldset>

                        <fieldset class="signup__group">
                            <legend class="signup__legend">Deelname</legend>
                            <div class="signup__fields">
                                <x-form.field name="visitor" label="Bezoeker" required>
                                    <x-form.select data-visitor-select :options="['1' => 'Ik kom alleen even kijken', '0' => 'Ik doe mee aan Nacht Van Cuijk']" />
                                </x-form.field>
                                <x-form.field name="snack_car" :label="'Frietkar (€ '.number_format((float) $event->snack_car_price, 2, ',', '.').')'" required>
                                    <x-form.select :options="['1' => 'Ja', '0' => 'Nee']" />
                                </x-form.field>
                            </div>
                        </fieldset>

                        {{-- A group of its own, so the legend names the radios. --}}
                        <fieldset class="signup__group" data-classroom-field aria-describedby="classroom_id-hint{{ $placeError ? ' classroom_id-error' : '' }}">
                            <legend class="signup__legend">Kies je plek</legend>
                            <p class="signup__hint" id="classroom_id-hint">{{ $allFull ? 'Er zijn geen lokalen met vrije plekken.' : 'Kies een lokaal' }}</p>
                            <div class="signup__places">
                                @foreach ($classrooms as $classroom)
                                    <x-public.place :id="$classroom->id" :number="$classroom->number" :capacity="$classroom->capacity" :taken="$classroom->signups_count"
                                        :checked="$chosen === (string) $classroom->id" :invalid="(bool) $placeError" />
                                @endforeach
                            </div>
                            @if ($placeError)
                                <span class="signup__places-error" id="classroom_id-error">{{ $placeError }}</span>
                            @endif
                        </fieldset>

                        <div class="signup__submit">
                            <x-form.checkbox name="wants_updates" label="Houd me per e-mail op de hoogte van volgende edities" class="signup__updates" />
                            <x-recaptcha />
                            <p class="signup__terms">Met het inschrijven ga je akkoord met de <a href="{{ route('terms') }}">algemene voorwaarden</a></p>
                            <x-button variant="large block">Inschrijven</x-button>
                        </div>
                    </form>
            @endif

            <aside class="signup__discord">
                <a class="public-section__link" href="https://discord.gg/3zhYPS3gZM" target="_blank" rel="noopener noreferrer">Open onze Discord</a>
            </aside>
        </div>
    </section>
</x-layouts.public>
