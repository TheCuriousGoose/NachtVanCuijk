@php
    $sections = [
        [null, [['layout-dashboard', 'Home', 'panel.home', ['panel.home']]]],
        ['Deelnemers', [
            ['user-check', 'Aan de deur', 'panel.check-in.index', ['panel.check-in.*']],
            ['users', 'Inschrijvingen', 'panel.signups.index', ['panel.signups.*']],
            ['inbox', 'Berichten', 'panel.messages.index', ['panel.messages.*']],
            ['trophy', 'Competities', 'panel.competitions.index', ['panel.competitions.*']],
        ]],
        ['Organisatie', [
            ['calendar-days', 'Edities', 'panel.events.index', ['panel.events.*']],
            ['file-text', "Pagina's", 'panel.pages.current', ['panel.pages.*']],
            ['panel-top', 'Menu en footer', 'panel.menu.index', ['panel.menu.*']],
            ['door-open', 'Klaslokalen', 'panel.classrooms.index', ['panel.classrooms.*']],
            ['gamepad-2', 'Games', 'panel.games.index', ['panel.games.*']],
            ['handshake', 'Sponsors', 'panel.sponsors.index', ['panel.sponsors.*']],
            ['history', 'Tijdlijn', 'panel.timeline.index', ['panel.timeline.*']],
            ['mail', 'Mailings', 'panel.mailings.index', ['panel.mailings.*', 'panel.opt-outs.*']],
        ]],
        ['Beheer', [['settings', 'Instellingen', 'panel.settings.general', ['panel.settings.*', 'panel.users.*', 'panel.mail.*']]]],
    ];
@endphp
<header {{ $attributes->class(['panel-nav']) }}>
    <div class="panel-nav__bar">
        <p class="panel-nav__title">Nacht van Cuijk <span class="panel-nav__subtitle">Beheer</span></p>
        <button type="button" class="panel-nav__toggle" data-nav-toggle aria-expanded="false" aria-controls="panel-nav-menu"><x-icon name="menu" />Menu</button>
    </div>
    @if ($selectedEvent)
        <form class="panel-event-selection" method="POST" action="{{ route('panel.event-selection.update') }}">
            @csrf
            <input type="hidden" name="from" value="{{ request()->route()?->getName() }}">
            <label class="panel-event-selection__label" for="panel-event-selection">Je werkt in editie</label>
            <div class="panel-event-selection__row">
                <select class="panel-event-selection__select" id="panel-event-selection" name="event">
                    @foreach ($eventChoices as $choice)
                        <option value="{{ $choice->id }}" @selected($choice->is($selectedEvent))>{{ $choice->formatted_date }}, {{ $choice->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="panel-event-selection__submit">Wissel</button>
            </div>
            <p class="panel-event-selection__state">{{ $selectedEvent->is_active ? 'Deze staat op de website.' : 'Deze staat niet op de website.' }}</p>
        </form>
    @endif
    <nav class="panel-nav__menu" id="panel-nav-menu" data-nav-menu data-open-class="panel-nav__menu--open" aria-label="Panelmenu">
        @foreach ($sections as [$heading, $links])
            <div class="panel-nav__section" @if ($heading) role="group" aria-labelledby="panel-nav-section-{{ $loop->index }}" @endif>
                @if ($heading)
                    <p class="panel-nav__heading" id="panel-nav-section-{{ $loop->index }}">{{ $heading }}</p>
                @endif
                @foreach ($links as [$icon, $label, $route, $active])
                    <a class="panel-nav__link" href="{{ route($route) }}" @if (request()->routeIs(...$active)) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}@if ($route === 'panel.messages.index' && ($unreadMessages ?? 0) > 0) <span class="panel-nav__count">{{ $unreadMessages }} nieuw</span>@endif</a>
                @endforeach
            </div>
        @endforeach
        <div class="panel-nav__group">
            <hr class="panel-nav__divider">
            <a class="panel-nav__link" href="{{ route('home') }}" target="_blank" rel="noopener noreferrer"><x-icon name="external-link" />Naar NVC Website</a>
            <a class="panel-nav__link" href="https://mail.denachtvancuijk.nl/SOGo/" target="_blank" rel="noopener noreferrer"><x-icon name="at-sign" />Naar Email</a>
            <form method="POST" action="{{ route('panel.logout') }}">
                @csrf
                <button type="submit" class="panel-nav__link"><x-icon name="log-out" />Uitloggen</button>
            </form>
        </div>
        <p class="panel-nav__credit">Gemaakt door: Justin Lama Perez</p>
    </nav>
</header>
