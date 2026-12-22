<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $comprobante->nombre() }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f4f4;font-family:Arial,Helvetica,sans-serif;color:#1a1a1a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:16px;">
        <tr>
            <td style="padding:32px;">
                <p style="margin:0 0 4px;font-size:13px;color:#6b6b6b;">{{ $empresa->razon_social ?? $empresa->nombre() }}@if ($empresa->ruc) · RUC {{ $empresa->ruc }}@endif</p>
                <h1 style="margin:0 0 24px;font-size:20px;">{{ $comprobante->nombre() }}</h1>
                <p style="margin:0 0 24px;font-size:15px;line-height:1.6;white-space:pre-line;">{{ $mensaje }}</p>
                <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;background:#f4f4f4;border-radius:12px;">
                    <tr>
                        <td style="padding:16px;font-size:14px;line-height:1.6;">
                            <strong>Fecha:</strong> {{ $comprobante->fecha_emision->format('d/m/Y') }}<br>
                            <strong>Total:</strong> S/ {{ number_format((float) $comprobante->total, 2) }}<br>
                            Adjuntamos el PDF y el XML del comprobante electrónico.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <p style="max-width:560px;margin:16px auto 0;font-size:12px;color:#8a8a8a;text-align:center;">Correo enviado por {{ $empresa->nombre() }}. Puedes verificar el comprobante en la web de SUNAT.</p>
</body>
</html>
