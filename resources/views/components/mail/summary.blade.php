{{-- The signup at a glance, like the confirmation page: the night on the left, the day on the right. --}}
@props(['event', 'time', 'endTime', 'location', 'address', 'day', 'month', 'name', 'place'])
<tr>
    <td bgcolor="#2a1b52" style="background-color:#2a1b52; color:#ffffff; border-radius:12px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td valign="top" style="padding:20px; text-align:left;">
                    <p style="margin:0 0 8px; font-weight:bold;">{{ $event }}</p>
                    <p style="margin:0 0 12px; font-family:Archivo, Arial, Helvetica, sans-serif; font-size:32px; font-weight:bold; line-height:1.1;">{{ $time }} <span style="font-size:16px;">t/m</span> {{ $endTime }}</p>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid #4a3a72;">
                        <tr>
                            <td width="60%" valign="top" style="padding:12px 8px 0 0; word-break:break-word;">
                                <span style="color:#d8d0ee; font-size:14px;">Naam</span><br><strong>{{ $name }}</strong>
                            </td>
                            <td width="40%" valign="top" style="padding:12px 0 0; word-break:break-word;">
                                <span style="color:#d8d0ee; font-size:14px;">Plek</span><br><strong>{{ $place }}</strong>
                            </td>
                        </tr>
                    </table>
                    <p style="margin:12px 0 0; font-size:15px; line-height:1.4;">{{ $location }}<br>{{ $address }}</p>
                </td>
                <td width="104" align="center" valign="middle" style="width:104px; padding:12px 20px 12px 4px; color:#ffb27d; text-align:center;">
                    <span style="display:block; font-family:Archivo, Arial, Helvetica, sans-serif; font-size:52px; font-weight:bold; line-height:1.1;">{{ $day }}</span>
                    <span style="display:block; font-weight:bold;">{{ $month }}</span>
                </td>
            </tr>
        </table>
    </td>
</tr>
<tr>
    <td height="16" style="height:16px; font-size:0; line-height:0;">&nbsp;</td>
</tr>
