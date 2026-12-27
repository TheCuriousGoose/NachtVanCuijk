<x-mail.layout :title="$site->organisationName().' - Inschrijving'">
    <x-mail.summary :event="$eventName" :time="$time" :end-time="$endTime" :location="$location" :address="$address" :day="$day" :month="$month" :name="$name" :place="$classroom ?? 'Bezoeker'" />
    <x-mail.card>
        <p style="margin:0 0 16px;">Beste {{ $name }},</p>
        <p style="margin:0 0 16px;">Bedankt dat je je hebt ingeschreven voor de {{ $site->organisationName() }}!</p>
        <p style="margin:0 0 16px;">Graag zien wij <strong>jou</strong> op <strong>{{ $date }}</strong> vanaf <strong>{{ $time }}</strong> uur op {{ $address }}.@if ($classroom !== null) In lokaal {{ $classroom }}.@endif</p>
        <p style="margin:0 0 16px;">{{ $snackCar }}</p>
        <p style="margin:0 0 16px;">
            @if ($calendarUrl !== null)
                <a href="{{ $calendarUrl }}" style="color:#4a1791;">Zet in je agenda</a><br>
            @endif
            <a href="{{ $routeUrl }}" style="color:#4a1791;">Route naar de locatie</a>
            @if ($competitionsUrl !== null)
                <br><a href="{{ $competitionsUrl }}" style="color:#4a1791;">Aanmelden voor competities</a>
            @endif
        </p>
        <p style="margin:0 0 16px;">Met vriendelijke groeten,<br>Team {{ $site->organisationName() }}</p>
        @if ($site->link('discord') !== null)
            <p style="margin:0;">Voor meer over {{ $site->organisationName() }},<br><a href="{{ $site->link('discord') }}" style="color:#4a1791;">kom naar onze Discord</a></p>
        @endif
    </x-mail.card>
</x-mail.layout>
