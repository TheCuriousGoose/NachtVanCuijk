@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.text>
{!! $bodyText !!}
@if ($buttonUrl !== null)

{!! $buttonLabel !!}: {!! $buttonUrl !!}
@endif
<x-slot:footer>

Je krijgt deze mail omdat je je eerder hebt ingeschreven voor de {!! $site->organisationName() !!}.
@if ($unsubscribeUrl !== null)
Uitschrijven voor deze mails: {!! $unsubscribeUrl !!}
@endif
</x-slot:footer>
</x-mail.text>
