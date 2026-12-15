<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <style>
    body { font-family: Arial, Helvetica, sans-serif; color: #1f2937; font-size: 13px; line-height: 1.4; }
    .header { background: #fff7ed; border-left: 4px solid #f68b1e; padding: 12px 16px; margin-bottom: 16px; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th { background: #f3f4f6; color: #374151; text-align: left; padding: 8px 10px; border: 1px solid #e5e7eb; text-transform: uppercase; font-size: 11px; }
    td { padding: 8px 10px; border: 1px solid #e5e7eb; vertical-align: top; }
    .age-warn { color: #b91c1c; font-weight: bold; }
    .badge { display: inline-block; padding: 2px 6px; border-radius: 4px; font-size: 11px; font-weight: bold; background: #ffedd5; color: #c2410c; margin-right: 4px; margin-bottom: 2px; }
  </style>
</head>
<body>
  <div class="header">
    <strong>{{ $subject }}</strong><br>
    <span style="color:#6b7280; font-size:12px;">Scope: {{ $scopeText }} &bull; Generated: {{ now()->format('Y-m-d H:i') }}</span>
  </div>

  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>Tracking #</th>
        <th>Client</th>
        <th>Payment Method</th>
        <th>Hub / Status</th>
        <th>Received Date</th>
        <th>Age</th>
        <th>Notes</th>
        <th>Flags</th>
      </tr>
    </thead>
    <tbody>
      @forelse($packages as $idx => $pkg)
        @php
          $dateDisplay = $pkg->received_date_text
            ?? ($pkg->received_date instanceof \Carbon\Carbon ? $pkg->received_date->format('Y-m-d') : ($pkg->received_date ?? 'Unknown'));
          $age = (int) ($pkg->age_days ?? 0);
        @endphp
        <tr>
          <td>{{ $idx + 1 }}</td>
          <td><strong>{{ $pkg->tracking_number ?? 'N/A' }}</strong></td>
          <td>{{ $pkg->customer_name ?? 'N/A' }}</td>
          <td>{{ !empty($pkg->payment_method) ? $pkg->payment_method : '—' }}</td>
          <td>{{ !empty($pkg->hub_status) ? $pkg->hub_status : '—' }}</td>
          <td>{{ $dateDisplay }}</td>
          <td class="{{ $age >= 7 ? 'age-warn' : '' }}">{{ $age }}d</td>
          <td>{{ !empty($pkg->notes) ? $pkg->notes : '—' }}</td>
          <td>
            @if(!empty($pkg->flags) && is_array($pkg->flags))
              @foreach($pkg->flags as $flag)
                <span class="badge">{{ $flag['label'] ?? '' }}</span>
              @endforeach
            @else
              @if(!empty($pkg->is_jumiapaypost)) <span class="badge">JumiaPayPost</span> @endif
              @if(!empty($pkg->detected_keyword)) <span class="badge">{{ $pkg->detected_keyword }}</span> @endif
              @if(!empty($pkg->detected_id_number)) <span class="badge">ID: {{ $pkg->detected_id_number }}</span> @endif
              @if(!empty($pkg->is_aging)) <span class="badge">{{ $age }}d Old</span> @endif
            @endif
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="9" style="text-align:center; color:#6b7280; padding:16px;">No matching packages found.</td>
        </tr>
      @endforelse
    </tbody>
  </table>
</body>
</html>