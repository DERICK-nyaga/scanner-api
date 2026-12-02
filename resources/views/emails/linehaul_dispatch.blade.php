<!DOCTYPE html>
<html>
<head>
    <style>
        body { font-family: Arial, sans-serif; background-color: #f8fafc; color: #334155; padding: 20px; }
        .container { max-width: 600px; background: #ffffff; padding: 24px; border-radius: 8px; border: 1px solid #e2e8f0; margin: 0 auto; }
        table { w-full; border-collapse: collapse; margin-top: 16px; width: 100%; }
        th, td { border: 1px solid #cbd5e1; padding: 8px 12px; text-align: left; font-size: 14px; }
        th { background-color: #f1f5f9; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Linehaul Package Handover Receipt</h2>
        <p><strong>Dispatch Reference:</strong> {{ $dispatch->dispatch_reference }}</p>
        <p><strong>Handed Over To:</strong> {{ $dispatch->handover_person_name }} ({{ $dispatch->handover_person_phone }})</p>
        <p><strong>Total Items Scanned:</strong> {{ count($packages) }}</p>
        
        <h3>Scanned Return Packages List</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Package Code / Barcode</th>
                </tr>
            </thead>
            <tbody>
                @foreach($packages as $index => $code)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td><code>{{ $code }}</code></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</body>
</html>