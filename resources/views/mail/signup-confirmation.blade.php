@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.layout :title="$site->organisationName().' - Inschrijving'">
    <x-mail.summary :event="$eventName" :time="$time" :end-time="$endTime" :location="$location" :address="$address" :day="$day" :month="$month" :name="$name" :place="$classroom ?? 'Bezoeker'" />
    <x-mail.card>
        <p style="margin:0 0 16px;">Beste, {{ $name }}</p>
        <p style="margin:0 0 16px;">Bedankt dat je je hebt ingeschreven voor de {{ $site->organisationName() }}!</p>
        <p style="margin:0 0 16px;">Graag zien wij <strong>jou</strong> op <strong>{{ $date }}</strong> vanaf <strong>{{ $time }}</strong> uur op {{ $address }}.@if ($classroom !== null) In lokaal {{ $classroom }}.@endif</p>
        @if ($snackCarPrice !== null)
            <p style="margin:0 0 16px;">Heb je gekozen voor de frietkar van &euro;&nbsp;{{ $snackCarPrice }}? Neem dit dan contant mee als je gaat inchecken!</p>
        @endif
        <p style="margin:0 0 16px;">Met vriendelijke groeten,<br>Team {{ $site->organisationName() }}</p>
        @if ($site->link('discord') !== null)
            <p style="margin:0;">Voor meer over {{ $site->organisationName() }},<br><a href="{{ $site->link('discord') }}" style="color:#4a1791;">Join onze discord</a></p>
        @endif
    </x-mail.card>
</x-mail.layout>
