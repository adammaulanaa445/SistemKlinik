<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $payment->invoice_number }}</title>
</head>
<body style="margin:0; padding:0; font-family:Arial, Verdana, sans-serif; font-size:13px; line-height:1.5; color:#1b1b18; background:#f4f4f4;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f4; padding:24px;">
<tr>
<td align="center">
    <div style="background:#fff; border-radius:8px; padding:28px 32px; max-width:640px; width:100%; box-shadow:0 1px 4px rgba(0,0,0,0.08);">
        <div style="text-align:center; border-bottom:3px solid #1a6f3c; padding-bottom:16px; margin-bottom:20px;">
            <h2 style="margin:0; font-size:20px; color:#1a6f3c; letter-spacing:0.5px;">SistemKlinik</h2>
            <p style="margin:4px 0 0 0; font-size:12px; color:#555;">Invoice Pembayaran</p>
        </div>

        <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
            <tr>
                <td style="padding:6px 0; vertical-align:top;">
                    <span style="color:#555; font-size:12px;">Nomor Invoice</span><br>
                    <strong style="display:block; font-size:14px;">{{ $payment->invoice_number }}</strong>
                </td>
                <td style="padding:6px 0; vertical-align:top;">
                    <span style="color:#555; font-size:12px;">Tanggal</span><br>
                    <strong style="display:block; font-size:14px;">{{ $payment->created_at->format('d/m/Y H:i') }}</strong>
                </td>
                <td style="padding:6px 0; vertical-align:top; text-align:right;">
                    <span style="color:#555; font-size:12px;">Pasien</span><br>
                    <strong style="display:block; font-size:14px;">{{ $visit->patient->user->name }}</strong>
                </td>
            </tr>
        </table>

        <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; margin-top:20px;">
            <tr>
                <td style="padding:6px 0; vertical-align:top;">
                    <span style="color:#555; font-size:12px;">Dokter</span><br>
                    <strong style="display:block; font-size:14px;">{{ $visit->doctor->user->name }}</strong>
                </td>
                <td style="padding:6px 0; vertical-align:top;">
                    <span style="color:#555; font-size:12px;">Poli</span><br>
                    <strong style="display:block; font-size:14px;">{{ $visit->polyclinic->name }}</strong>
                </td>
                <td style="padding:6px 0; vertical-align:top; text-align:right;">
                    <span style="color:#555; font-size:12px;">Total</span><br>
                    <strong style="display:block; font-size:14px;">Rp {{ number_format($bill['total'], 0, ',', '.') }}</strong>
                </td>
            </tr>
        </table>

        <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; margin-top:24px;">
            <thead style="background:#f5f5f5;">
                <tr>
                    <th style="border:1px solid #ddd; padding:8px 10px; text-align:left; font-size:12px;">Item</th>
                    <th style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Qty</th>
                    <th style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Harga</th>
                    <th style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <tr style="border-bottom:1px solid #eee;">
                    <td style="border:1px solid #ddd; padding:8px 10px; font-size:12px;">Biaya Konsultasi</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">1</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Rp {{ number_format($bill['consultation_fee'], 0, ',', '.') }}</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Rp {{ number_format($bill['consultation_fee'], 0, ',', '.') }}</td>
                </tr>
                @foreach($bill['medicines'] as $m)
                <tr style="border-bottom:1px solid #eee;">
                    <td style="border:1px solid #ddd; padding:8px 10px; font-size:12px;">{{ $m['medicine'] }}</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">{{ $m['quantity'] }}</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Rp {{ number_format($m['price'], 0, ',', '.') }}</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:12px;">Rp {{ number_format($m['subtotal'], 0, ',', '.') }}</td>
                </tr>
                @endforeach
                <tr style="font-weight:bold; background:#fafafa;">
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:13px;" colspan="3">Total</td>
                    <td style="border:1px solid #ddd; padding:8px 10px; text-align:right; font-size:13px;">Rp {{ number_format($bill['total'], 0, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>

        <p style="margin-top:28px; font-size:13px; color:#555; text-align:center;">Status: <strong style="color:#1a6f3c;">{{ $payment->status }}</strong></p>
    </div>
</td>
</tr>
</table>
</body>
</html>
