{{-- Plain text is not HTML: escaping would show "van &#039;t Hof". Names cannot contain line breaks. --}}
@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.text>
Beste, {!! $name !!}

Bedankt dat je je hebt ingeschreven voor de {!! $site->organisationName() !!}!

Graag zien wij jou op {{ $date }} vanaf {{ $time }} uur op {!! $address !!}.@if ($classroom !== null) In lokaal {!! $classroom !!}.@endif

@if ($snackCarPrice !== null)

Heb je gekozen voor de frietkar van € {{ $snackCarPrice }}? Neem dit dan contant mee als je gaat inchecken!
@endif

Met vriendelijke groeten,
Team {!! $site->organisationName() !!}
@if ($site->link('discord') !== null)

Voor meer over {!! $site->organisationName() !!}:
Join onze discord: {!! $site->link('discord') !!}
@endif
</x-mail.text>
