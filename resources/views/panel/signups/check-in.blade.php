@php
    $price = $event ? '€ '.number_format((float) $event->snack_car_price, 2, ',', '.') : '';
    $done = session('check_in');
@endphp
<x-layouts.panel title="Aan de deur" class="check-in-page">
    <x-panel.page-header title="Aan de deur">
        @if ($event)
            <x-button :href="route('panel.signups.create', ['return' => ['event' => $event->id]])" variant="secondary small"><x-icon name="plus" /> Nieuwe inschrijving</x-button>
        @endif
    </x-panel.page-header>

    <x-alert type="success" :message="session('success')" />
    @if ($errors->any())
        <x-alert type="error" message="Niet opgeslagen. Probeer het opnieuw." />
    @endif

    @if ($event === null)
        <x-alert>Er is nog geen editie. <a href="{{ route('panel.events.create') }}">Maak eerst een editie.</a></x-alert>
    @else
        <div class="check-in" data-check-in data-state-url="{{ route('panel.check-in.state') }}" data-reload-url="{{ route('panel.check-in.index') }}" data-latest="{{ $latest }}">
            <p class="check-in__event">
                {{ $event->select_label }}
                @unless ($event->is_active)
                    <strong class="check-in__warning">Let op: dit is niet de editie op de website.</strong>
                @endunless
            </p>

            <div class="check-in__bar">
                <form class="check-in__search" method="GET" action="{{ route('panel.check-in.index') }}" role="search" data-check-in-search-form>
                    <label class="check-in__label" for="check-in-q">Zoek op naam of leerlingnummer</label>
                    <input class="check-in__input" id="check-in-q" type="search" name="q" value="{{ $search }}" maxlength="100"
                        autocomplete="off" autocapitalize="none" spellcheck="false" enterkeyhint="search" data-check-in-search {{ $done ? '' : 'autofocus' }}>
                    <x-button variant="secondary" class="check-in__submit" data-check-in-submit>Zoek</x-button>
                </form>
                <p class="check-in__counts">
                    <span><strong class="check-in__number" data-check-in-count="present">{{ $counts['present'] }}</strong> van <span data-check-in-count="total">{{ $counts['total'] }}</span> binnen</span>
                    <span class="check-in__paid">Frietkar betaald: <span data-check-in-count="paid">{{ $counts['paid'] }}</span> van <span data-check-in-count="snack">{{ $counts['snack'] }}</span></span>
                </p>
            </div>

            <div class="check-in__alert" role="alert" data-check-in-alert hidden></div>
            <p class="check-in__notice" role="status" data-check-in-notice hidden></p>
            <p class="check-in__live" aria-live="polite" data-check-in-live></p>

            <ul class="check-in__list">
                @foreach ($signups as $signup)
                    @php($mine = $done && $done['id'] === $signup->id ? $done : null)
                    <li class="check-in__row" id="signup-{{ $signup->id }}" data-check-in-row="{{ $signup->id }}" data-name="{{ $signup->full_name }}"
                        data-search="{{ mb_strtolower("{$signup->full_name} {$signup->student_number} {$signup->email}") }}"
                        @if ($found !== null && ! isset($found[$signup->id])) hidden @endif>
                        <p class="check-in__person">
                            <span class="check-in__name">{{ $signup->full_name }}</span>
                            <span class="check-in__room">{{ $signup->is_visitor ? 'Bezoeker' : ($signup->classroom ? 'Lokaal '.$signup->classroom->number : 'Geen lokaal') }}</span>
                        </p>
                        <form class="check-in__actions" method="POST" action="{{ route('panel.check-in.update', $signup->id) }}" data-check-in-form>
                            @csrf
                            @method('PATCH')
                            @if ($search !== '')
                                <input type="hidden" name="q" value="{{ $search }}">
                            @endif
                            <button type="submit" class="check-in__button" name="is_present" value="{{ $signup->is_present ? 0 : 1 }}"
                                aria-pressed="{{ $signup->is_present ? 'true' : 'false' }}" aria-label="Binnen: {{ $signup->full_name }}"
                                @if ($mine && $mine['field'] === 'is_present') autofocus @endif>Binnen</button>
                            @if ($signup->wants_snack_car || $signup->has_paid_snack_car)
                                <button type="submit" class="check-in__button" name="has_paid_snack_car" value="{{ $signup->has_paid_snack_car ? 0 : 1 }}"
                                    aria-pressed="{{ $signup->has_paid_snack_car ? 'true' : 'false' }}" aria-label="Betaald {{ $price }}: {{ $signup->full_name }}"
                                    @if ($mine && $mine['field'] === 'has_paid_snack_car') autofocus @endif>Betaald {{ $price }}</button>
                            @else
                                <span class="check-in__none">Geen frietkar</span>
                            @endif
                        </form>
                        <p class="check-in__message" data-check-in-message>{{ $mine['message'] ?? '' }}</p>
                    </li>
                @endforeach
            </ul>

            <p class="check-in__empty" data-check-in-empty @if ($signups->isNotEmpty() && ($found === null || $found !== [])) hidden @endif>
                {{ $signups->isEmpty() ? 'Er zijn nog geen inschrijvingen.' : 'Niemand gevonden.' }}
                <a href="{{ route('panel.signups.create', ['return' => ['event' => $event->id]]) }}">Nieuwe inschrijving</a>
            </p>
        </div>
    @endif
</x-layouts.panel>
