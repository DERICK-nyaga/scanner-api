<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Apply for a Position</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 py-10 px-4">
<div class="max-w-3xl mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 p-8">
    <h1 class="text-2xl font-bold text-slate-900">Job Application Portal</h1>
    <p class="text-sm text-slate-500 mt-1">Complete your details and upload the required documents. Uploading your ID/Passport or KRA PIN will attempt automatic OCR extraction.</p>

    @if(session('success'))
        <div class="mt-4 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mt-4 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('careers.store') }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-5">
        @csrf

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">Full Name *</label>
                <input type="text" name="full_name" value="{{ old('full_name') }}" required class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Position Applied *</label>
                <input type="text" name="position_applied" value="{{ old('position_applied') }}" required class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Email Address *</label>
                <input type="email" name="email" value="{{ old('email') }}" required class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Phone Number *</label>
                <input type="text" name="phone" value="{{ old('phone') }}" required placeholder="07XXXXXXXX" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">National ID / Passport Number *</label>
                <input type="text" id="id_number" name="id_number" value="{{ old('id_number') }}" required class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
                <span id="ocr_id_status" class="text-xs text-slate-500"></span>
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">KRA PIN *</label>
                <input type="text" id="kra_pin" name="kra_pin" value="{{ old('kra_pin') }}" required placeholder="A001234567Z" class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm uppercase">
                <span id="ocr_kra_status" class="text-xs text-slate-500"></span>
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium mb-1">Residential Address *</label>
            <input type="text" name="address" value="{{ old('address') }}" required class="w-full rounded-lg border-slate-300 border px-3 py-2 text-sm">
        </div>

        <hr class="border-slate-200">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium mb-1">ID / Passport Scan (Triggers OCR) *</label>
                <input type="file" name="id_passport_doc" accept=".pdf,.jpg,.jpeg,.png" required onchange="runOcr(this, 'id_passport')" class="w-full text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">KRA PIN Certificate (Triggers OCR) *</label>
                <input type="file" name="kra_pin_doc" accept=".pdf,.jpg,.jpeg,.png" required onchange="runOcr(this, 'kra_pin')" class="w-full text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Application Letter (PDF/DOC) *</label>
                <input type="file" name="application_letter" accept=".pdf,.doc,.docx" required class="w-full text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">CV / Resume (PDF/DOC) *</label>
                <input type="file" name="cv" accept=".pdf,.doc,.docx" required class="w-full text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Letter of Recommendation (Optional)</label>
                <input type="file" name="recommendation_letter" accept=".pdf,.doc,.docx" class="w-full text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium mb-1">Other Supporting Documents</label>
                <input type="file" name="other_docs[]" multiple accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="w-full text-sm">
            </div>
        </div>

        <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-semibold py-3 rounded-lg transition">
            Submit Application
        </button>
    </form>
</div>

<script>
async function runOcr(input, type) {
    if (!input.files || !input.files[0]) return;
    const statusEl = document.getElementById(type === 'id_passport' ? 'ocr_id_status' : 'ocr_kra_status');
    statusEl.textContent = 'Scanning document with OCR...';

    const formData = new FormData();
    formData.append('document', input.files[0]);
    formData.append('type', type);

    try {
        const res = await fetch('{{ route("careers.ocr") }}', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: formData
        });
        const data = await res.json();
        if (data.success && data.extracted) {
            if (data.extracted.id_number) document.getElementById('id_number').value = data.extracted.id_number;
            if (data.extracted.kra_pin) document.getElementById('kra_pin').value = data.extracted.kra_pin;
            statusEl.textContent = '✓ Extracted automatically. Please verify.';
            statusEl.className = 'text-xs text-emerald-600';
        } else {
            statusEl.textContent = data.message || 'Please enter manually.';
            statusEl.className = 'text-xs text-amber-600';
        }
    } catch (e) {
        statusEl.textContent = 'OCR unavailable. Please enter manually.';
    }
}
</script>
</body>
</html>