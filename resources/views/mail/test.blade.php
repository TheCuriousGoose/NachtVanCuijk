@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.layout :title="$site->organisationName().' - Testmail'">
    <x-mail.card>
        <p style="margin:0 0 16px;">Dit is een testmail van de website van de {{ $site->organisationName() }}.</p>
        <p style="margin:0;">Komt deze mail aan, dan werkt het versturen van e-mail. Verstuurd op {{ $sentAt }}.</p>
    </x-mail.card>
</x-mail.layout>
