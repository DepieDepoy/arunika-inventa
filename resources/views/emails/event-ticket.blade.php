@php $t = fn (string $id, string $eng) => $en ? $eng : $id; @endphp
<!DOCTYPE html>
<html lang="{{ $en ? 'en' : 'id' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $t('Tiket Anda', 'Your ticket') }} · {{ $event->title }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f7fb;font-family:Arial, Helvetica, sans-serif;color:#0f1b2d;">
<table width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f5f7fb;padding:32px 15px;">
    <tr>
        <td align="center">
            <table width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
                <tr>
                    <td align="center" style="padding:30px 30px 10px;">
                        <img src="{{ asset('assets/images/auth/vasetra.png') }}" alt="VASETRA" style="max-width:200px;width:100%;height:auto;">
                    </td>
                </tr>
                <tr>
                    <td style="padding:10px 36px 8px;font-size:15px;line-height:1.7;">
                        <p style="margin:0 0 12px;">{{ $t('Halo', 'Hi') }} <b>{{ $r->name }}</b>,</p>
                        <p style="margin:0 0 12px;">
                            {{ $t('Terima kasih sudah mendaftar di booth Vasetra pada', 'Thank you for registering at the Vasetra booth at') }}
                            <b>{{ $event->title }}</b>.
                            {{ $t('Tunjukkan tiket QR Anda ke tim kami di booth.', 'Please show your QR ticket to our team at the booth.') }}
                        </p>
                    </td>
                </tr>
                <tr>
                    <td align="center" style="padding:6px 36px 4px;">
                        <div style="font-size:12px;color:#5b6b82;text-transform:uppercase;letter-spacing:2px;">{{ $t('Kode tiket', 'Ticket code') }}</div>
                        <div style="font-size:30px;font-weight:bold;letter-spacing:5px;color:#0b2447;margin:6px 0 18px;">{{ $r->ticket_code }}</div>
                        <a href="{{ $url }}" style="display:inline-block;background:#1f5fbf;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:10px;">
                            {{ $t('Buka tiket QR', 'Open QR ticket') }}
                        </a>
                    </td>
                </tr>
                <tr>
                    <td style="padding:22px 36px 30px;font-size:13px;line-height:1.7;color:#5b6b82;">
                        @if($event->dateLabel($en ? 'en' : 'id'))<div>{{ $t('Tanggal', 'Date') }}: {{ $event->dateLabel($en ? 'en' : 'id') }}</div>@endif
                        @if($event->venue)<div>{{ $t('Lokasi', 'Venue') }}: {{ $event->venue }}</div>@endif
                        @if($event->booth)<div>Booth: {{ $event->booth }}</div>@endif
                        <div style="margin-top:12px;">{{ $t('Bila tombol tidak bisa diklik, buka:', 'If the button does not work, open:') }}<br><a href="{{ $url }}" style="color:#1f5fbf;word-break:break-all;">{{ $url }}</a></div>
                    </td>
                </tr>
            </table>
            <div style="font-size:12px;color:#8592a6;margin-top:14px;">Vasetra · Asset Lifecycle Platform</div>
        </td>
    </tr>
</table>
</body>
</html>
