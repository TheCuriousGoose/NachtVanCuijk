@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.text>
Dit is een testmail van de website van de {!! $site->organisationName() !!}.

Komt deze mail aan, dan werkt het versturen van e-mail. Verstuurd op {{ $sentAt }}.
</x-mail.text>
