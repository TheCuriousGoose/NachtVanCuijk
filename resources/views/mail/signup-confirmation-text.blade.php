{{-- Unescaped: plain text is not HTML. Names cannot hold line breaks. --}}
<x-mail.text>
Beste {!! $name !!},

Bedankt dat je je hebt ingeschreven voor de {!! $site->organisationName() !!}!

Graag zien wij jou op {{ $date }} vanaf {{ $time }} uur op {!! $address !!}.@if ($classroom !== null) In lokaal {!! $classroom !!}.@endif


{!! $snackCar !!}

@if ($calendarUrl !== null)
Zet in je agenda: {!! $calendarUrl !!}
@endif
Route naar de locatie: {!! $routeUrl !!}
@if ($competitionsUrl !== null)
Aanmelden voor competities: {!! $competitionsUrl !!}
@endif

Met vriendelijke groeten,
Team {!! $site->organisationName() !!}
@if ($site->link('discord') !== null)

Voor meer over {!! $site->organisationName() !!}:
Kom naar onze Discord: {!! $site->link('discord') !!}
@endif
</x-mail.text>
