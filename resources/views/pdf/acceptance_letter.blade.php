<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 36px 48px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 12px;
            color: #1f2937;
            margin: 0;
        }
        .header-fallback {
            border-bottom: 2px solid #0f172a;
            padding-bottom: 12px;
            margin-bottom: 22px;
        }
        .header-fallback h1 {
            margin: 0;
            font-size: 18px;
            letter-spacing: 0.04em;
            color: #0f172a;
        }
        .letterhead-img {
            width: 100%;
            max-height: 120px;
            object-fit: contain;
            margin-bottom: 18px;
        }
        .sig-block {
            margin-top: 28px;
        }
        .sig-scramble-wrap {
            margin: 8px 0 6px;
            padding: 6px 10px;
            border-bottom: 1.5px solid #0f172a;
            display: inline-block;
            min-width: 240px;
            background: #f8fafc;
        }
        .sig-glyph {
            display: inline-block;
            font-family: "DejaVu Serif", Georgia, serif;
            font-style: italic;
            font-weight: bold;
            font-size: 20px;
            color: #0f172a;
            letter-spacing: 0.06em;
        }
        .sig-sub-scramble {
            display: block;
            font-family: DejaVu Sans Mono, monospace;
            font-size: 8px;
            color: #64748b;
            letter-spacing: 0.14em;
            margin-top: 2px;
        }
        .verify-box {
            margin-top: 28px;
            padding: 10px 14px;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            font-size: 10px;
            line-height: 1.55;
        }
        .status-expired {
            margin-top: 6px;
            padding: 6px 8px;
            border: 1px solid #fecaca;
            background: #fef2f2;
            color: #991b1b;
            font-weight: bold;
        }
        .status-active {
            margin-top: 6px;
            color: #065f46;
            font-weight: bold;
        }
    </style>
</head>
<body>
    @php
        $letterheadPath = public_path('assets/letterhead.png');
        $signaturePath  = public_path('assets/signature.png');
        $letterheadB64  = is_file($letterheadPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($letterheadPath)) : null;
        $signatureB64   = is_file($signaturePath)  ? 'data:image/png;base64,' . base64_encode(file_get_contents($signaturePath))  : null;

        $issuedAt    = $signature->issued_at ?? now();
        $expiresAt   = $expiresAt ?? ($signature->expires_at ?? $issuedAt->copy()->addYear());
        $isExpired   = now()->greaterThanOrEqualTo($expiresAt);

        $signerName  = $signerName ?? ($signature->signer_name ?? 'Authorized Signatory');
        $signerTitle = $signerTitle ?? ($signature->signer_title ?? 'Management');
        $signerStyle = $signerStyle ?? ($signature->signer_style ?? 'scribble');

        // Deterministic scramble seed derived from signer details + signature UID
        $seedHex = hash('sha256', $signerName . '|' . $signerTitle . '|' . ($signature->signature_uid ?? ''));
        $chars = preg_split('//u', $signerName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $offsets = [];

        foreach ($chars as $idx => $ch) {
            $byte = hexdec(substr($seedHex, ($idx * 2) % 62, 2));
            $dy = (($byte % 9) - 4); // -4px to +4px vertical jitter
            $offsets[] = ['ch' => $ch, 'dy' => $dy];
        }

        // Use persisted SIG-MARK so the PDF matches database verification
        $sigMark = $sigMark
            ?? ($signature->sig_mark ?? null)
            ?? strtoupper(substr(hash('sha256', ($signature->signature_uid ?? '') . '|' . $signerName . '|' . $signerTitle), 0, 14));

        $signerHash = $signature->signer_hash ?? null;
    @endphp

    @if($letterheadB64)
        <img src="{{ $letterheadB64 }}" class="letterhead-img" alt="Company Letterhead">
    @else
        <div class="header-fallback">
            <h1>{{ config('app.name', 'PickUp Hub') }}</h1>
            <div>Operations &amp; Careers Desk &middot; {{ config('mail.from.address') }}</div>
        </div>
    @endif

    <p><strong>Date:</strong> {{ now()->format('F d, Y') }}</p>
    <p><strong>Ref:</strong> {{ $application->application_uid }}</p>

    <p style="margin-top: 18px;">
        <strong>{{ strtoupper($application->full_name) }}</strong><br>
        ID / Passport: {{ $application->id_number }}<br>
        Address: {{ $application->address }}<br>
        Tel: {{ $application->phone }} | Email: {{ $application->email }}
    </p>

    <h3 style="margin-top: 22px; text-decoration: underline;">
        RE: OFFICIAL OFFER OF ACCEPTANCE &ndash; {{ strtoupper($application->position_applied) }}
    </h3>

    <p>Dear {{ $application->full_name }},</p>
    <p>
        Following the review of your application (Ref: <strong>{{ $application->application_uid }}</strong>),
        management has approved your application for <strong>{{ $application->position_applied }}</strong>.
    </p>

    @if($application->admin_reason)
        <p><strong>Remarks:</strong> {{ $application->admin_reason }}</p>
    @endif

    <p>
        <strong>Validity Notice:</strong> This acceptance letter and its verification hash are valid for
        <strong>1 year</strong> from issuance (<strong>{{ $issuedAt->format('F d, Y') }}</strong> to
        <strong>{{ $expiresAt->format('F d, Y') }}</strong>).
    </p>

    <div class="sig-block">
        <p>Yours faithfully,</p>

        <div class="sig-scramble-wrap">
            @if($signerStyle === 'hash_scramble')
                <span class="sig-glyph">{{ $sigMark }}</span>
            @else
                @foreach($offsets as $item)
                    <span class="sig-glyph" style="position: relative; top: {{ $item['dy'] }}px;">{{ $item['ch'] === ' ' ? '&nbsp;' : e($item['ch']) }}</span>
                @endforeach
            @endif

            {{-- SVG scribble overlay (DomPDF-safe) --}}
            <svg width="240" height="22" viewBox="0 0 240 22" style="display:block;margin-top:2px;">
                <path d="M4 14 Q 28 3, 52 15 T 104 12 T 156 16 T 212 10 L 236 13"
                      fill="none" stroke="#0f172a" stroke-width="1.6" stroke-opacity="0.65" />
                @if($signerStyle === 'scribble')
                    <path d="M18 19 C 60 6, 95 20, 140 9 S 205 18, 232 8"
                          fill="none" stroke="#334155" stroke-width="1.1" stroke-dasharray="4 3" />
                @endif
            </svg>

            <span class="sig-sub-scramble">SIG-MARK: {{ $sigMark }}</span>
        </div>

        <p style="margin: 4px 0 0;">
            <strong>{{ $signerName }}</strong><br>
            <span>{{ $signerTitle }}</span>
        </p>

        @if($signatureB64 && $signerStyle === 'stamp_image')
            <img src="{{ $signatureB64 }}" style="height: 45px; margin-top: 6px;" alt="Signature">
        @endif
    </div>

    <div class="verify-box">
        <strong>Digital Verification Stamp</strong><br>
        Authorized Signatory: <strong>{{ $signerName }}</strong> ({{ $signerTitle }})<br>
        Signature UID: <code>{{ $signature->signature_uid }}</code><br>
        SIG-MARK: <code>{{ $sigMark }}</code><br>
        Issued On: <strong>{{ $issuedAt->format('F d, Y H:i') }}</strong><br>
        Expires On (1-Year Hash Validity): <strong>{{ $expiresAt->format('F d, Y H:i') }}</strong><br>
        @if($signerHash)
            Signatory HMAC-SHA256: <code>{{ substr($signerHash, 0, 24) }}...</code><br>
        @endif
        Verification Hash (SHA-256): <code>{{ substr($signature->document_hash, 0, 24) }}...</code><br>
        Verify online: <strong>{{ $verifyUrl }}</strong>

        @if($isExpired)
            <div class="status-expired">
                HASH EXPIRED: This verification hash expired on {{ $expiresAt->format('F d, Y H:i') }}. Please resubmit an updated application.
            </div>
        @else
            <div class="status-active">
                Hash Status: Active until {{ $expiresAt->format('F d, Y') }}
            </div>
        @endif
    </div>
</body>
</html>