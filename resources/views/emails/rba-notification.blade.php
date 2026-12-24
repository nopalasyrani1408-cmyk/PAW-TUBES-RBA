<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $mailSubject }}</title>
</head>
<body style="font-family: 'Plus Jakarta Sans', Arial, sans-serif; background-color: #FFF7ED; color: #1F2937; margin: 0; padding: 24px;">
    <div style="max-width: 560px; margin: 0 auto; background: #FFFFFF; border: 1px solid #E5E7EB; border-radius: 16px; padding: 28px;">
        <div style="font-size: 13px; font-weight: 700; color: #2563EB; margin-bottom: 6px;">Rumah Belajar Anakku (RBA)</div>
        <h1 style="font-size: 20px; font-weight: 700; color: #1E3A8A; margin: 0 0 14px;">{{ $mailSubject }}</h1>
        @if($recipientName)
            <p style="font-size: 14px; margin: 0 0 10px;">Halo {{ $recipientName }},</p>
        @endif
        <p style="font-size: 14px; line-height: 1.65; color: #374151; margin: 0 0 20px; white-space: pre-line;">{{ $bodySummary }}</p>
        @if($actionUrl && $actionLabel)
            <p style="margin: 0 0 22px;">
                <a href="{{ $actionUrl }}" style="display: inline-block; background: #2563EB; color: #FFFFFF; text-decoration: none; font-weight: 600; font-size: 14px; padding: 11px 20px; border-radius: 10px;">{{ $actionLabel }}</a>
            </p>
        @endif
        <hr style="border: none; border-top: 1px solid #E5E7EB; margin: 20px 0 14px;">
        <p style="font-size: 12px; color: #6B7280; margin: 0;">
            Email otomatis Rumah Belajar Anakku, Sawangan Permai, Depok. Tidak melampirkan berkas bukti pembayaran demi keamanan data keluarga.
        </p>
    </div>
</body>
</html>
