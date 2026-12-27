@props(['event' => null])
@inject('menu', 'App\Services\SiteMenu')
@inject('settings', 'App\Services\SiteSettings')
@php
    // The footer shows where the current edition is. It must never take a page down, so a failing database is ignored.
    $event ??= rescue(fn () => \App\Models\Event::current(), report: false);
    $locationName = $event?->location_label ?? $settings->locationName();
    $locationAddress = $event?->address_label ?? $settings->locationAddress();
@endphp
<footer {{ $attributes->class(['public-footer']) }}>
    <div class="public-footer__inner">
        <div class="public-footer__brand">
            <img class="public-footer__logo" src="{{ asset('images/home/logo.png') }}" width="720" height="208" loading="lazy" alt="{{ $settings->organisationName() }}">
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
    @if (filled($settings->get('footer_copyright')))
        <p class="public-footer__copyright">{{ $settings->get('footer_copyright') }}</p>
    @endif
</footer>
