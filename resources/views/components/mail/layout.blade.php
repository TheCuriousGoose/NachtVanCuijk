{{-- The look of the public site in e-mail form: tables and inline styles, because mail programs know
     little else. The px sizes are on purpose, see the spec. It reads well without web fonts and without
     images: the header is a dark band, so the alt text of the white logo stays visible.
     The slot holds table rows: x-mail.card and x-mail.summary. --}}
@props(['title'])
@inject('site', 'App\Services\Settings\SiteSettings')
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $title }}</title>
</head>
<body style="margin:0; padding:0; background-color:#0c0718;" bgcolor="#0c0718">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#0c0718" style="background-color:#0c0718;">
    <tr>
        <td align="center" style="padding:24px 8px;">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:600px; font-family:Figtree, Arial, Helvetica, sans-serif; font-size:16px; line-height:1.55;">
                <tr>
                    <td align="center" bgcolor="#0a0613" style="background-color:#0a0613; padding:20px 24px; border-radius:4px;">
                        <img src="{{ asset('images/logo.png') }}" width="240" height="64" alt="{{ $site->organisationName() }}" style="display:block; width:240px; max-width:100%; height:auto; border:0; color:#ffffff; font-family:Archivo, Arial, Helvetica, sans-serif; font-size:28px; font-weight:bold; text-align:center;">
                    </td>
                </tr>
                <tr>
                    <td height="16" style="height:16px; font-size:0; line-height:0;">&nbsp;</td>
                </tr>
                {{ $slot }}
                <tr>
                    <td style="padding:20px 24px 0; color:#f6f1ff; font-size:14px; text-align:center;">
                        <a href="https://nachtvancuijk.nl" style="color:#ffb27d;">nachtvancuijk.nl</a>
                        @if ($site->publicEmail() !== null)
                            <br><a href="mailto:{{ $site->publicEmail() }}" style="color:#ffb27d;">{{ $site->publicEmail() }}</a>
                        @endif
                        {{ $footer ?? '' }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
