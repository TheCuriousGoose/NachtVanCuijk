@php
    // Thirteen items in four short groups; a section stays active on its sub pages.
    $sections = [
        [null, [['Home', 'panel.home', ['panel.home']]]],
        ['Deelnemers', [
            ['Aanmeldingen', 'panel.signups.index', ['panel.signups.*']],
            ['Berichten', 'panel.messages.index', ['panel.messages.*']],
            ['Competitie', 'panel.competitions.index', ['panel.competitions.*']],
            ['Hotlaps', 'panel.hot-laps.index', ['panel.hot-laps.*']],
        ]],
        ['Organisatie', [
            ['Edities', 'panel.events.index', ['panel.events.*']],
            ["Pagina's", 'panel.pages.current', ['panel.pages.*', 'panel.blocks.*']],
            ['Klaslokalen', 'panel.classrooms.index', ['panel.classrooms.*']],
            ['Games', 'panel.games.index', ['panel.games.*']],
            ['Sponsors', 'panel.sponsors.index', ['panel.sponsors.*']],
            ['Tijdlijn', 'panel.timeline.index', ['panel.timeline.*']],
            ['Mailings', 'panel.mailings.index', ['panel.mailings.*', 'panel.opt-outs.*']],
        ]],
        ['Beheer', [['Instellingen', 'panel.settings.index', ['panel.settings.*', 'panel.users.*', 'panel.mail.*']]]],
    ];
@endphp
<header {{ $attributes->class(['panel-nav']) }}>
    <div class="panel-nav__bar">
        <p class="panel-nav__title">Nacht van Cuijk <span class="panel-nav__subtitle">Control Panel</span></p>
        <button type="button" class="panel-nav__toggle" data-nav-toggle aria-expanded="false" aria-controls="panel-nav-menu">Menu</button>
    </div>
    <nav class="panel-nav__menu" id="panel-nav-menu" data-nav-menu data-open-class="panel-nav__menu--open" aria-label="Panelmenu">
        @foreach ($sections as [$heading, $links])
            <div class="panel-nav__section" @if ($heading) role="group" aria-labelledby="panel-nav-section-{{ $loop->index }}" @endif>
                @if ($heading)
                    <p class="panel-nav__heading" id="panel-nav-section-{{ $loop->index }}">{{ $heading }}</p>
                @endif
                @foreach ($links as [$label, $route, $active])
                    <a class="panel-nav__link" href="{{ route($route) }}" @if (request()->routeIs(...$active)) aria-current="page" @endif>{{ $label }}@if ($route === 'panel.messages.index' && ($unreadMessages ?? 0) > 0) <span class="panel-nav__count">{{ $unreadMessages }} nieuw</span>@endif</a>
                @endforeach
            </div>
        @endforeach
        <div class="panel-nav__group">
            <hr class="panel-nav__divider">
            <a class="panel-nav__link" href="{{ route('home') }}" target="_blank" rel="noopener noreferrer">Naar NVC Website</a>
            <a class="panel-nav__link" href="https://mail.denachtvancuijk.nl/SOGo/" target="_blank" rel="noopener noreferrer">Naar Email</a>
            <form method="POST" action="{{ route('panel.logout') }}">
                @csrf
                <button type="submit" class="panel-nav__link">Uitloggen</button>
            </form>
        </div>
        <p class="panel-nav__credit">Gemaakt door: Justin Lama Perez</p>
    </nav>
</header>
