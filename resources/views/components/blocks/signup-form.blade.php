@props(['block', 'event', 'data' => [], 'page' => 'signup', 'heading' => 'h2', 'reverse' => false])
@php
    $editor = \App\Support\Content\EditorMarkupRenderer::from($data, $event);
    $preview = $data['preview'] ?? false;
    $inert = $editor->on || $preview;
    $classrooms = $data['classrooms'] ?? collect();
    $title = \App\Support\Content\EventPlaceholders::plain($block->title, $event);
    $discord = $site->link('discord');
@endphp
<section{{ $editor->block($block) }} class="public-section public-section--page">
    <div class="public-section__inner public-section__inner--form">
        @if ($editor->on || filled($title))
            <{{ $heading }} class="public-section__title"{{ $editor->field('title') }}>{{ $editor->text($block->title) }}</{{ $heading }}>
        @endif
        <p class="signup__when">{{ $event ? $event->formatted_date.' · aanvang vanaf '.$event->formatted_time : 'Datum volgt' }}</p>
        <x-editor.rich-text :editor="$editor" name="body" :text="$block->body" :event="$event" class="signup__intro" />

        @unless ($inert)
            <x-alert type="error" :message="session('error')" class="form-alert" tabindex="-1" autofocus />
            @if ($errors->any() && $event?->signups_open)
                <x-alert type="error" class="form-alert" tabindex="-1" autofocus>Je inschrijving is niet verstuurd. Kijk bij de velden met een melding.</x-alert>
            @endif
        @endunless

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
                $visitor = old('visitor');
                $visitor = is_scalar($visitor) ? (string) $visitor : '';
                $visitorError = $errors->first('visitor');
            @endphp
            <form class="signup__form" @if ($inert) method="dialog" @else method="POST" action="{{ route('signup.store') }}" @endif>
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
                        <x-form.field name="student_number" label="Leerlingnummer" hint="Heb je geen leerlingnummer? Vul dan je postcode in." required>
                            <x-form.input maxlength="50" placeholder="Je leerlingnummer/postcode hier..." />
                        </x-form.field>
                        <x-form.field name="email" label="E-mailadres" hint="Let op: vul geen KW1C-adres in." required>
                            <x-form.input type="email" autocomplete="email" maxlength="255" placeholder="Je e-mailadres hier..." />
                        </x-form.field>
                    </div>
                </fieldset>

                <fieldset class="signup__group">
                    <legend class="signup__legend">Deelname</legend>
                    <div class="signup__fields">
                        <fieldset class="signup__choice" @if ($visitorError) aria-describedby="visitor-error" @endif>
                            <legend class="form-field__label">Wat kom je doen?<span class="form-field__required">(verplicht)</span></legend>
                            <div class="signup__options">
                                @foreach (['0' => 'Meedoen', '1' => 'Alleen kijken'] as $value => $text)
                                    <label class="signup__option" for="visitor-{{ $value }}">
                                        <input type="radio" id="visitor-{{ $value }}" name="visitor" value="{{ $value }}" data-visitor-choice required
                                            @checked($visitor === (string) $value) @if ($visitorError) aria-invalid="true" @endif>
                                        <span>{{ $text }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($visitorError)
                                <span class="form-field__error" id="visitor-error">{{ $visitorError }}</span>
                            @endif
                        </fieldset>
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
                            <x-public.classroom-choice :id="$classroom->id" :number="$classroom->number" :capacity="$classroom->capacity" :taken="$classroom->signups_count"
                                :checked="$chosen === (string) $classroom->id" :invalid="(bool) $placeError" />
                        @endforeach
                    </div>
                    @if ($placeError)
                        <span class="signup__places-error" id="classroom_id-error">{{ $placeError }}</span>
                    @endif
                </fieldset>

                <div class="signup__submit">
                    <x-form.checkbox name="wants_updates" label="Houd me per e-mail op de hoogte van volgende edities" class="signup__updates" />
                    @unless ($inert)
                        <x-recaptcha />
                    @endunless
                    <p class="signup__terms">Met het inschrijven ga je akkoord met de <a href="{{ route('terms') }}">algemene voorwaarden</a></p>
                    @if ($preview)
                        <p class="signup__terms">In het voorbeeld kun je niets versturen.</p>
                    @endif
                    <x-button variant="large block" :disabled="$preview"><x-editor.button-label :editor="$editor" :block="$block" :event="$event" /></x-button>
                </div>
            </form>
        @endif

        @if ($editor->on && ! $event?->signups_open)
            {{ $editor->note(true, 'De knop van het formulier, dat nu niet te zien is:') }}
            <x-button type="button" variant="large block"><x-editor.button-label :editor="$editor" :block="$block" :event="$event" /></x-button>
        @endif

        @if ($discord !== null)
            <aside class="signup__discord">
                <a class="public-section__link" href="{{ $discord }}" target="_blank" rel="noopener noreferrer">Open onze Discord</a>
            </aside>
        @endif
    </div>
</section>
