@props(['event' => null])
@php
    // The footer shows where the current edition is. It must never take a page down, so a failing database is ignored.
    $event ??= rescue(fn () => \App\Models\Event::current(), report: false);
    $locationName = $event?->location_label ?? \App\Models\Event::DEFAULT_LOCATION_NAME;
    $locationAddress = $event?->address_label ?? \App\Models\Event::DEFAULT_LOCATION_ADDRESS;
    $pages = [
        ['label' => 'Over ons', 'route' => 'about'],
        ['label' => 'Inschrijven', 'route' => 'signup.create'],
        ['label' => 'Competities', 'route' => 'competitions.create'],
        ['label' => 'Make-A-Wish', 'route' => 'make-a-wish'],
        ['label' => 'Contact', 'route' => 'contact'],
    ];
    $socials = [
        'Instagram' => 'https://www.instagram.com/nachtvancuijk/',
        'Discord' => 'https://discord.gg/3zhYPS3gZM',
        'Facebook' => 'https://www.facebook.com/NachtvanCuijk/',
    ];
@endphp
<footer {{ $attributes->class(['public-footer']) }}>
    <div class="public-footer__inner">
        <div class="public-footer__brand">
            <img class="public-footer__logo" src="{{ asset('images/home/logo.png') }}" width="720" height="208" loading="lazy" alt="Nacht van Cuijk">
            <address class="public-footer__address">{{ $locationName }}<br>{{ $locationAddress }}</address>
        </div>
        <ul class="public-footer__list">
            @foreach ($pages as $page)
                <li><a class="public-footer__link" href="{{ route($page['route']) }}">{{ $page['label'] }}</a></li>
            @endforeach
        </ul>
        <ul class="public-footer__list">
            @foreach ($socials as $name => $url)
                <li><a class="public-footer__link public-footer__link--social" href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $name }}</a></li>
            @endforeach
            <li><a class="public-footer__link" href="{{ route('terms') }}" @if (request()->routeIs('terms')) aria-current="page" @endif>Algemene voorwaarden</a></li>
        </ul>
    </div>
    <p class="public-footer__copyright">Copyright &copy; Nacht Van Cuijk</p>
</footer>
