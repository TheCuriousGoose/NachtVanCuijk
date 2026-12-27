<x-mail.layout title="Nacht van Cuijk - Inschrijving">
    <x-mail.summary :event="$eventName" :time="$time" :end-time="$endTime" :location="$location" :address="$address" :day="$day" :month="$month" :name="$name" :place="$classroom ?? 'Bezoeker'" />
    <x-mail.card>
        <p style="margin:0 0 16px;">Beste, {{ $name }}</p>
        <p style="margin:0 0 16px;">Bedankt dat je je hebt ingeschreven voor de Nacht van Cuijk!</p>
        <p style="margin:0 0 16px;">Graag zien wij <strong>jou</strong> op <strong>{{ $date }}</strong> vanaf <strong>{{ $time }}</strong> uur op {{ $address }}.@if ($classroom !== null) In lokaal {{ $classroom }}.@endif</p>
        @if ($snackCarPrice !== null)
            <p style="margin:0 0 16px;">Heb je gekozen voor de frietkar van &euro;&nbsp;{{ $snackCarPrice }}? Neem dit dan contant mee als je gaat inchecken!</p>
        @endif
        <p style="margin:0 0 16px;">Met vriendelijke groeten,<br>Team Nacht van Cuijk</p>
        <p style="margin:0;">Voor meer over Nacht van Cuijk,<br><a href="https://discord.gg/3zhYPS3gZM" style="color:#4a1791;">Join onze discord</a></p>
    </x-mail.card>
</x-mail.layout>
