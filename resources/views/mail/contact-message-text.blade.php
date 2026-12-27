{{-- Plain text is not HTML, so nothing is escaped. Name and address cannot contain line breaks. --}}
<x-mail.text>
Er is een bericht binnengekomen via de contactpagina.

Van: {!! $name !!} ({!! $email !!})

{!! $body !!}

Beantwoord deze mail om te reageren, of bekijk het bericht in het panel:
{!! $url !!}
</x-mail.text>
