{{-- Plain text is not HTML: escaping would show "van &#039;t Hof". Names cannot contain line breaks. --}}
<x-mail.text>
Beste, {!! $name !!}

Bedankt dat je je hebt ingeschreven voor de Nacht van Cuijk!

Graag zien wij jou op {{ $date }} vanaf {{ $time }} uur op {!! $address !!}.@if ($classroom !== null) In lokaal {!! $classroom !!}.@endif

@if ($snackCarPrice !== null)

Heb je gekozen voor de frietkar van € {{ $snackCarPrice }}? Neem dit dan contant mee als je gaat inchecken!
@endif

Met vriendelijke groeten,
Team Nacht van Cuijk

Voor meer over Nacht van Cuijk:
Join onze discord: https://discord.gg/3zhYPS3gZM
</x-mail.text>
