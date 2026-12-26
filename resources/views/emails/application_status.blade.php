<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Application Status Update</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.6;">
    <p>Dear {{ $application->full_name }},</p>

    <p>
        There is an update regarding your job application for <strong>{{ $application->position_applied }}</strong>
        (UID: <strong>{{ $application->application_uid }}</strong>).
    </p>

    <p>
        <strong>Current Status:</strong> {{ strtoupper(str_replace('_', ' ', $application->status)) }}
    </p>

    @if($application->admin_reason)
        <p>
            <strong>Remarks / Reason:</strong><br>
            {{ $application->admin_reason }}
        </p>
    @endif

    @if($application->status === 'approved')
        @php
            $signature = $application->signature;
            $issuedAt = $signature?->issued_at ?? $application->reviewed_at ?? now();
            $expiresAt = $signature?->expires_at ?? $issuedAt->copy()->addYear();
            $reapplyUrl = route('careers.apply');
            $acceptUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'careers.offer.response',
                $expiresAt,
                ['application' => $application->id, 'decision' => 'accept']
            );
            $rejectUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'careers.offer.response',
                $expiresAt,
                ['application' => $application->id, 'decision' => 'reject']
            );
        @endphp

        <p>
            Congratulations. Your official acceptance letter is attached to this email as a PDF.
        </p>

        <div style="background:#f8fafc;border:1px solid #cbd5e1;padding:12px 14px;border-radius:6px;margin:16px 0;">
            <strong>Acceptance Letter Validity (1 Year):</strong><br>
            Issued On: <strong>{{ $issuedAt->format('F d, Y') }}</strong><br>
            Expected Expiration Date: <strong>{{ $expiresAt->format('F d, Y') }}</strong>
            @if($signature?->signature_uid)
                <br>Signature UID: <code>{{ $signature->signature_uid }}</code>
            @endif
        </div>

        <p style="margin: 18px 0;">
            <strong>Respond to Your Offer:</strong><br>
            <a href="{{ $acceptUrl }}"
               style="display:inline-block;margin:8px 8px 0 0;padding:10px 16px;background:#059669;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">
                Accept Offer
            </a>
            <a href="{{ $rejectUrl }}"
               style="display:inline-block;margin:8px 0 0 0;padding:10px 16px;background:#e11d48;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">
                Reject Offer
            </a>
        </p>

        <p>
            Please note that this acceptance letter is valid for <strong>1 year</strong>. Approximately
            <strong>45 days before expiration</strong>, we will send you a reminder to submit your
            updated details and documents again.
        </p>

        <p>
            When updating or renewing your application, you can use the careers portal link below:<br>
            <a href="{{ $reapplyUrl }}"
               style="display:inline-block;margin-top:6px;padding:10px 16px;background:#0284c7;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">
                Open Careers Application Portal
            </a>
        </p>

        <p style="font-size:12px;color:#475569;">
            Direct link: <a href="{{ $reapplyUrl }}">{{ $reapplyUrl }}</a>
        </p>
    @endif

    <p>Regards,<br>{{ config('app.name', 'PickUp Hub') }} Careers Team</p>
</body>
</html>