@props(['overlay' => false])
@inject('menu', 'App\Services\Settings\SiteMenu')
@inject('settings', 'App\Services\Settings\SiteSettings')
@php
    // Single source for the desktop and the small screen menu; changed in the panel under Menu en footer.
    $links = $menu->header();
    $button = $menu->button();
    $name = $settings->chosen('organisation_name') ?? 'Nacht Van Cuijk';
@endphp
<header {{ $attributes->class(['public-nav', 'public-nav--overlay' => $overlay]) }}>
    <div class="public-nav__inner">
        <a class="public-nav__logo" href="{{ route('home') }}">
            <img class="public-nav__logo-image" src="{{ asset('images/home/logo.png') }}" width="720" height="208" alt="Het logo van {{ $name }}">
        </a>
        @if ($links !== [])
            <button type="button" class="public-nav__toggle" data-nav-toggle aria-label="Menu" aria-expanded="false" aria-controls="public-nav-menu">
                <span class="public-nav__bar"></span>
                <span class="public-nav__bar"></span>
                <span class="public-nav__bar"></span>
            </button>
            <nav class="public-nav__menu" id="public-nav-menu" data-nav-menu data-open-class="public-nav__menu--open" aria-label="Hoofdmenu">
                <ul class="public-nav__list">
                    @foreach ($links as ['label' => $label, 'link' => $link])
                        {{-- Home only shows on small screens: elsewhere the logo is the way home. --}}
                        <li @class(['public-nav__item', 'public-nav__item--mobile-only' => $link->isHome()])>
                            <a class="public-nav__link" href="{{ $link->url }}" @if ($link->external) target="_blank" rel="noopener noreferrer" @endif @if ($link->isCurrent()) aria-current="page" @endif>{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        @endif
        {{-- Outside the menu: signing up stays in reach on small screens. --}}
        @if ($button !== null)
            <a class="public-nav__link public-nav__link--cta" href="{{ $button['link']->url }}" @if ($button['link']->external) target="_blank" rel="noopener noreferrer" @endif @if ($button['link']->isCurrent()) aria-current="page" @endif>{{ $button['label'] }}</a>
        @endif
    </div>
</header>
