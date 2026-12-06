<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Station Discrepancy Report</title>
</head>
<body style="margin:0;padding:24px;background-color:#f4f6f9;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    @php
        $missingList = is_array($missingItems ?? null) ? array_values($missingItems) : [];
        $unexpectedList = is_array($unexpectedItems ?? null) ? array_values($unexpectedItems) : [];
        $missingTotal = count($missingList);
        $unexpectedTotal = count($unexpectedList);
        $omittedCount = is_array($filteredInvalidScans ?? null) ? count($filteredInvalidScans) : 0;
        $breakdownRows = array_values(array_filter(
            is_array($discrepancies ?? null) ? $discrepancies : [],
            static fn ($row): bool => is_array($row) && in_array($row['type'] ?? '', ['Missing', 'Unexpected'], true)
        ));
    @endphp

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:720px;margin:0 auto;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
        <tr>
            <td style="background-color:#111827;color:#ffffff;padding:18px 24px;">
                <div style="font-size:12px;text-transform:uppercase;letter-spacing:0.06em;color:#9ca3af;">PickUp Hub Operations</div>
                <h2 style="margin:4px 0 0;font-size:18px;font-weight:600;">Discrepancy Report — {{ $stationLabel }}</h2>
            </td>
        </tr>

        <tr>
            <td style="padding:20px 24px;">
                <p style="margin:0 0 16px;font-size:13px;color:#4b5563;">
                    <strong>Station:</strong> {{ $stationLabel }}<br>
                    @if (!empty($station->name))
                        <strong>Name:</strong> {{ $station->name }}<br>
                    @endif
                    @if (!empty($generatedAt))
                        <strong>Generated At:</strong> {{ $generatedAt }}
                    @endif
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;margin-bottom:20px;font-size:13px;">
                    <tr>
                        <td style="background:#fef3c7;border:1px solid #fde68a;border-radius:6px;text-align:center;">
                            <div style="font-size:18px;font-weight:700;color:#92400e;">{{ $missingTotal }}</div>
                            <div style="color:#92400e;">Missing Total</div>
                        </td>
                        <td width="10"></td>
                        <td style="background:#e0f2fe;border:1px solid #bae6fd;border-radius:6px;text-align:center;">
                            <div style="font-size:18px;font-weight:700;color:#075985;">{{ $unexpectedTotal }}</div>
                            <div style="color:#075985;">Unexpected Valid Total</div>
                        </td>
                        <td width="10"></td>
                        <td style="background:#f3f4f6;border:1px solid #d1d5db;border-radius:6px;text-align:center;">
                            <div style="font-size:18px;font-weight:700;color:#374151;">{{ $omittedCount }}</div>
                            <div style="color:#374151;">Omitted Invalid Total</div>
                        </td>
                    </tr>
                </table>

                <h3 style="margin:0 0 8px;font-size:14px;color:#111827;">Missing Items ({{ $missingTotal }})</h3>
                @if ($missingTotal > 0)
                    <ul style="margin:0 0 16px;padding-left:20px;font-size:13px;color:#374151;">
                        @foreach ($missingList as $code)
                            <li style="margin-bottom:3px;"><strong>{{ $code }}</strong></li>
                        @endforeach
                    </ul>
                @else
                    <p style="margin:0 0 16px;font-size:13px;color:#6b7280;">None</p>
                @endif

                <h3 style="margin:0 0 8px;font-size:14px;color:#111827;">Unexpected Valid Items ({{ $unexpectedTotal }})</h3>
                @if ($unexpectedTotal > 0)
                    <ul style="margin:0 0 16px;padding-left:20px;font-size:13px;color:#374151;">
                        @foreach ($unexpectedList as $code)
                            <li style="margin-bottom:3px;"><strong>{{ $code }}</strong></li>
                        @endforeach
                    </ul>
                @else
                    <p style="margin:0 0 16px;font-size:13px;color:#6b7280;">None</p>
                @endif

                <div style="margin:0 0 18px;padding:10px 14px;background-color:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;font-size:13px;color:#374151;line-height:1.6;">
                    <div><strong>Missing Items Total:</strong> {{ $missingTotal }}</div>
                    <div><strong>Unexpected Valid Items Total:</strong> {{ $unexpectedTotal }}</div>
                    <div><strong>Omitted Invalid / Untraceable Scans Total:</strong> {{ $omittedCount }}</div>
                </div>

                <h3 style="margin:0 0 8px;font-size:14px;color:#111827;">Reconciliation Breakdown</h3>
                <table width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;font-size:13px;border:1px solid #e5e7eb;">
                    <thead>
                        <tr style="background-color:#f9fafb;text-align:left;">
                            <th style="border-bottom:1px solid #e5e7eb;">Code</th>
                            <th style="border-bottom:1px solid #e5e7eb;">Type</th>
                            <th style="border-bottom:1px solid #e5e7eb;">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($breakdownRows as $row)
                            <tr>
                                <td style="border-bottom:1px solid #f3f4f6;font-weight:600;white-space:nowrap;">{{ $row['code'] ?? '' }}</td>
                                <td style="border-bottom:1px solid #f3f4f6;white-space:nowrap;">{{ $row['type'] ?? '' }}</td>
                                <td style="border-bottom:1px solid #f3f4f6;color:#4b5563;">{{ $row['detail'] ?? '' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" style="padding:14px;text-align:center;color:#6b7280;">No discrepancy rows recorded.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>