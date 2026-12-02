<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Station Discrepancy Report</title>
  <style>
    body {
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      background-color: #f1f5f9;
      color: #0f172a;
      margin: 0;
      padding: 0;
      -webkit-font-smoothing: antialiased;
    }
    .email-wrapper {
      max-width: 650px;
      margin: 0 auto;
      padding: 24px;
    }
    .email-card {
      background: #ffffff;
      border-radius: 16px;
      overflow: hidden;
      border: 1px solid #e2e8f0;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }
    .email-header {
      background: linear-gradient(135deg, #0f172a 0%, #0f766e 100%);
      color: #ffffff;
      padding: 24px 32px;
    }
    .email-header h1 {
      margin: 0 0 4px 0;
      font-size: 20px;
      font-weight: 700;
      letter-spacing: -0.025em;
    }
    .email-header p {
      margin: 0;
      font-size: 13px;
      color: #99f6e4;
    }
    .email-body {
      padding: 32px;
    }
    .meta-box {
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      padding: 16px 20px;
      margin-bottom: 24px;
    }
    .meta-row {
      display: flex;
      justify-content: space-between;
      font-size: 13px;
      margin-bottom: 8px;
    }
    .meta-row:last-child {
      margin-bottom: 0;
    }
    .meta-label {
      color: #64748b;
      font-weight: 600;
    }
    .meta-value {
      color: #0f172a;
      font-weight: 700;
    }
    .table-title {
      font-size: 14px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      color: #475569;
      margin-bottom: 12px;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 24px;
    }
    th {
      background: #f1f5f9;
      color: #475569;
      font-size: 11px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      text-align: left;
      padding: 10px 12px;
      border-bottom: 2px solid #e2e8f0;
    }
    td {
      padding: 12px;
      font-size: 13px;
      border-bottom: 1px solid #f1f5f9;
      vertical-align: middle;
    }
    .badge {
      display: inline-block;
      padding: 4px 10px;
      border-radius: 9999px;
      font-size: 11px;
      font-weight: 700;
      text-transform: capitalize;
    }
    .badge-missing {
      background: #fee2e2;
      color: #991b1b;
      border: 1px solid #fecaca;
    }
    .badge-unexpected {
      background: #fef3c7;
      color: #92400e;
      border: 1px solid #fde68a;
    }
    .code-text {
      font-family: monospace;
      font-weight: 700;
      color: #0f172a;
    }
    .email-footer {
      background: #f8fafc;
      padding: 20px 32px;
      text-align: center;
      font-size: 12px;
      color: #94a3b8;
      border-top: 1px solid #e2e8f0;
    }
  </style>
</head>
<body>
  <div class="email-wrapper">
    <div class="email-card">
      <!-- Header -->
      <div class="email-header">
        <h1>Station Discrepancy & Reconciliation Report</h1>
        <p>Automated Scan Audit Summary • Flexcom Logistics</p>
      </div>

      <!-- Body Content -->
      <div class="email-body">
        <div class="meta-box">
          <div class="meta-row">
            <span class="meta-label">Station ID / Hub:</span>
            <span class="meta-value">{{ $station->unique_identifier ?? 'N/A' }}</span>
          </div>
          <div class="meta-row">
            <span class="meta-label">Manager In Charge:</span>
            <span class="meta-value">{{ $station->manager_name ?? 'Station Attendant' }}</span>
          </div>
          <div class="meta-row">
            <span class="meta-label">Reconciliation Timestamp:</span>
            <span class="meta-value">{{ now()->format('Y-m-d H:i:s') }}</span>
          </div>
          <div class="meta-row">
            <span class="meta-label">Total Discrepancies Flagged:</span>
            <span class="meta-value" style="color: #e11d48;">{{ count($discrepancies) }} items</span>
          </div>
        </div>

        <div class="table-title">Flagged Discrepancies Breakdown</div>

        @if(empty($discrepancies))
          <p style="font-size: 13px; color: #64748b; font-style: italic;">No discrepancies recorded. All scanned items match master manifest constraints.</p>
        @else
          <table>
            <thead>
              <tr>
                <th>Tracking Number</th>
                <th>Hub Code</th>
                <th>Status</th>
                <th>Aging</th>
                <th>Note / Remarks</th>
              </tr>
            </thead>
            <tbody>
              @foreach($discrepancies as $item)
                <tr>
                  <td><span class="code-text">{{ $item['code'] ?? '—' }}</span></td>
                  <td style="color: #475569; font-weight: 600;">{{ $item['hub'] ?? 'KE-3PL-Flexcom' }}</td>
                  <td>
                    @if(($item['status'] ?? '') === 'missing')
                      <span class="badge badge-missing">✕ Missing</span>
                    @else
                      <span class="badge badge-unexpected">⚠ Unexpected</span>
                    @endif
                  </td>
                  <td><strong style="color: #334155;">{{ $item['aging'] ?? 0 }}d</strong></td>
                  <td style="color: #64748b; font-size: 12px;">{{ $item['note'] ?? '—' }}</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        @endif

        <p style="font-size: 12px; color: #64748b; line-height: 1.5; margin-top: 24px;">
          <strong>Note:</strong> Per company policy and cycle-count guidelines, missing parcels left unaccounted for or unauthorized swaps/losses will incur attendant verification responsibility. Please address these discrepancies immediately.
        </p>
      </div>

      <!-- Footer -->
      <div class="email-footer">
        <p>&copy; {{ date('Y') }} Flexcom Enterprises Logistics Partner. All rights reserved.</p>
      </div>
    </div>
  </div>
</body>
</html>