@props(['event' => null])
@php
    // The footer shows where the given edition is, else the one on the website.
    $event ??= $activeEdition;
    $locationName = $event?->location_label ?? $site->locationName();
    $locationAddress = $event?->address_label ?? $site->locationAddress();
@endphp
<footer {{ $attributes->class(['public-footer']) }}>
    <div class="public-footer__inner">
        <div class="public-footer__brand">
            <img class="public-footer__logo" src="{{ asset('images/home/logo.png') }}" width="720" height="208" loading="lazy" alt="{{ $site->organisationName() }}">
            <address class="public-footer__address">{{ $locationName }}<br>{{ $locationAddress }}</address>
        </div>
        @foreach ($menu->footer() as $column)
            <div class="public-footer__column">
                @if (filled($column['heading']))
                    <h2 class="public-footer__heading">{{ $column['heading'] }}</h2>
                @endif
                <ul class="public-footer__list">
                    @foreach ($column['links'] as ['label' => $label, 'link' => $link])
                        <li><a @class(['public-footer__link', 'public-footer__link--social' => $link->external]) href="{{ $link->url }}" @if ($link->external) target="_blank" rel="noopener noreferrer" @endif @if ($link->isTerms() && $link->isCurrent()) aria-current="page" @endif>{{ $label }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
    @if (filled($site->get('footer_copyright')))
        <p class="public-footer__copyright">{{ $site->get('footer_copyright') }}</p>
    @endif
</footer>
