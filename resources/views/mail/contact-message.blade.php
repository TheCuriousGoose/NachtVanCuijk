@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.layout :title="$site->organisationName().' - Nieuw bericht via de website'">
    <x-mail.card>
        <p style="margin:0 0 16px;">Er is een bericht binnengekomen via de contactpagina.</p>
        <p style="margin:0 0 16px;"><strong>{{ $name }}</strong><br>{{ $email }}</p>
        <p style="margin:0 0 16px;">{!! nl2br(e($body)) !!}</p>
        <p style="margin:0;">Beantwoord deze mail om te reageren, of <a href="{{ $url }}" style="color:#5b1f8a;">bekijk het bericht in het panel</a>.</p>
    </x-mail.card>
</x-mail.layout>
