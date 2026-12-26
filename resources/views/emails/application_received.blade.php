<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Application Received</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6;">
    <p>Dear {{ $application->full_name }},</p>

    <p>
        We have received your job application for <strong>{{ $application->position_applied }}</strong>.
        Your application is currently <strong>pending review</strong>.
    </p>

    <p>
        <strong>Application UID:</strong> {{ $application->application_uid }}<br>
        <strong>Submitted On:</strong> {{ $application->created_at?->format('F d, Y H:i') ?? now()->format('F d, Y H:i') }}
    </p>

    <p>
        Please keep your Application UID for future reference. We will notify you once an administrator
        logs receipt and a final decision is made.
    </p>

    <p>Regards,<br>{{ config('app.name', 'PickUp Hub') }} Careers Team</p>
</body>
</html>