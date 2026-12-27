@inject('site', 'App\Services\Settings\SiteSettings')
<x-mail.layout :title="$title">
    <x-mail.card>
        {{-- Markdown with raw HTML stripped and unsafe links removed; values are escaped in MailingMail. --}}
        {!! $bodyHtml !!}
        @if ($buttonUrl !== null)
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 0;">
                <tr>
                    <td bgcolor="#b100fe" style="background-color:#b100fe; border-radius:8px;">
                        <a href="{{ $buttonUrl }}" style="display:inline-block; padding:12px 20px; color:#ffffff; font-weight:bold; text-decoration:none;">{{ $buttonLabel }}</a>
                    </td>
                </tr>
            </table>
        @endif
    </x-mail.card>
    <x-slot:footer>
        <p style="margin:16px 0 0;">
            Je krijgt deze mail omdat je je eerder hebt ingeschreven voor de {{ $site->organisationName() }}.<br>
            @if ($unsubscribeUrl !== null)
                <a href="{{ $unsubscribeUrl }}" style="color:#ffb27d;">Uitschrijven voor deze mails</a>
            @else
                Uitschrijven voor deze mails (de link werkt alleen in de echte mailing)
            @endif
        </p>
    </x-slot:footer>
</x-mail.layout>
