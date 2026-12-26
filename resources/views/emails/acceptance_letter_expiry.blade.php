<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Acceptance Letter Renewal Reminder</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6;">
    <p>Dear {{ $signature->recipient_name }},</p>

    <p>
        Your acceptance letter (Signature UID: <strong>{{ $signature->signature_uid }}</strong>)
        carries a 1-year validity period and will expire on
        <strong>{{ $signature->expires_at?->format('F d, Y') }}</strong>
        ({{ $daysRemaining }} days remaining).
    </p>

    <p>
        Please submit your updated details and documents before expiration using the link below:
    </p>

    <p>
        <a href="{{ $reapplyUrl }}"
           style="display:inline-block;padding:10px 16px;background:#0284c7;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">
            Update &amp; Resubmit Application
        </a>
    </p>

    <p style="font-size:12px;color:#475569;">
        Direct link: <a href="{{ $reapplyUrl }}">{{ $reapplyUrl }}</a>
    </p>

    <p>Regards,<br>{{ config('app.name', 'PickUp Hub') }} Careers Team</p>
</body>
</html>