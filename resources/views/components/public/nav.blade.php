@props(['overlay' => false])
@php
    // Single source for the desktop and the small screen menu.
    $links = [
        // On wide screens the logo is the way home.
        ['label' => 'Home', 'route' => 'home', 'active' => 'home', 'mobileOnly' => true],
        ['label' => 'Over ons', 'route' => 'about', 'active' => 'about'],
        ['label' => 'Competities', 'route' => 'competitions.create', 'active' => 'competitions.*'],
        ['label' => 'Make-A-Wish', 'route' => 'make-a-wish', 'active' => 'make-a-wish'],
        ['label' => 'Contact', 'route' => 'contact', 'active' => 'contact'],
    ];
@endphp
<header {{ $attributes->class(['public-nav', 'public-nav--overlay' => $overlay]) }}>
    <div class="public-nav__inner">
        <a class="public-nav__logo" href="{{ route('home') }}">
            <img class="public-nav__logo-image" src="{{ asset('images/home/logo.png') }}" width="720" height="208" alt="Het logo van Nacht Van Cuijk">
        </a>
        <button type="button" class="public-nav__toggle" data-nav-toggle aria-label="Menu" aria-expanded="false" aria-controls="public-nav-menu">
            <span class="public-nav__bar"></span>
            <span class="public-nav__bar"></span>
            <span class="public-nav__bar"></span>
        </button>
        <nav class="public-nav__menu" id="public-nav-menu" data-nav-menu data-open-class="public-nav__menu--open" aria-label="Hoofdmenu">
            <ul class="public-nav__list">
                @foreach ($links as $link)
                    <li @class(['public-nav__item', 'public-nav__item--mobile-only' => $link['mobileOnly'] ?? false])>
                        <a class="public-nav__link" href="{{ route($link['route']) }}" @if (request()->routeIs($link['active'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>
        {{-- Outside the menu: signing up stays in reach on small screens. --}}
        <a class="public-nav__link public-nav__link--cta" href="{{ route('signup.create') }}" @if (request()->routeIs('signup.*')) aria-current="page" @endif>Inschrijven</a>
    </div>
</header>
