@extends('layouts.app')

@section('content')
<div class="max-w-5xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <div>
            <a href="{{ route('admin.applications.index') }}" class="text-sm text-slate-500 hover:text-slate-800">&larr; Back to Applications</a>
            <h1 class="text-2xl font-bold text-slate-900 mt-1">{{ $application->full_name }}</h1>
            <p class="text-sm text-slate-500">
                UID: <code class="font-mono text-slate-700">{{ $application->application_uid }}</code>
                &middot; Applied for: <strong>{{ $application->position_applied }}</strong>
            </p>
        </div>

        @php
            $badge = match($application->status) {
                'approved' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
                'received' => 'bg-blue-100 text-blue-800 border-blue-200',
                default    => 'bg-amber-100 text-amber-800 border-amber-200',
            };
        @endphp
        <span class="px-3 py-1 rounded-full text-xs font-semibold border uppercase tracking-wide {{ $badge }}">
            {{ $application->status }}
        </span>
    </div>

    @if(session('success'))
        <div class="mb-5 p-4 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="mb-5 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Left Column: Details & Documents --}}
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                <h2 class="text-base font-semibold text-slate-900 mb-4">Applicant Information</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-slate-500">Email</dt>
                        <dd class="font-medium text-slate-900">{{ $application->email }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Phone</dt>
                        <dd class="font-medium text-slate-900">{{ $application->phone }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">ID / Passport Number</dt>
                        <dd class="font-mono font-medium text-slate-900">{{ $application->id_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">KRA PIN</dt>
                        <dd class="font-mono font-medium text-slate-900">{{ $application->kra_pin }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-slate-500">Residential Address</dt>
                        <dd class="font-medium text-slate-900">{{ $application->address }}</dd>
                    </div>
                </dl>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-base font-semibold text-slate-900">Uploaded Documents</h2>
                    <a href="{{ route('admin.applications.preview-letter', $application) }}"
                       target="_blank"
                       class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                        Preview Acceptance Letter PDF &rarr;
                    </a>
                </div>
                <div class="space-y-2 text-sm">
                    @php
                        $docs = [
                            'application_letter'    => ['label' => 'Application Letter', 'path' => $application->application_letter_path],
                            'cv'                    => ['label' => 'CV / Resume', 'path' => $application->cv_path],
                            'id_passport_doc'       => ['label' => 'ID / Passport Scan', 'path' => $application->id_passport_doc_path],
                            'kra_pin_doc'           => ['label' => 'KRA PIN Certificate', 'path' => $application->kra_pin_doc_path],
                            'recommendation_letter' => ['label' => 'Letter of Recommendation', 'path' => $application->recommendation_letter_path],
                            'acceptance_letter'     => ['label' => 'Generated Acceptance Letter (PDF)', 'path' => $application->acceptance_letter_path],
                        ];
                    @endphp

                    @foreach($docs as $key => $doc)
                        @if($doc['path'])
                            <div class="flex items-center justify-between py-2 px-3 rounded-lg bg-slate-50 border border-slate-100">
                                <span class="font-medium text-slate-700">{{ $doc['label'] }}</span>
                                <a href="{{ route('admin.applications.document', ['application' => $application, 'type' => $key]) }}"
                                   target="_blank"
                                   class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                                    View / Download &rarr;
                                </a>
                            </div>
                        @endif
                    @endforeach

                    @if(!empty($application->other_docs_paths))
                        @foreach($application->other_docs_paths as $idx => $otherPath)
                            <div class="flex items-center justify-between py-2 px-3 rounded-lg bg-slate-50 border border-slate-100">
                                <span class="font-medium text-slate-700">Supporting Document #{{ $idx + 1 }}</span>
                                <a href="{{ route('admin.applications.document', ['application' => $application, 'type' => 'other_' . $idx]) }}"
                                   target="_blank"
                                   class="text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                                    View / Download &rarr;
                                </a>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>

            @if($application->signature)
                <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-6">
                    <h2 class="text-base font-semibold text-emerald-900 mb-2">Digital Signature &amp; Verification</h2>
                    <p class="text-sm text-emerald-800">
                        Signature UID: <code class="font-mono font-semibold">{{ $application->signature->signature_uid }}</code><br>
                        Status: <strong class="uppercase">{{ $application->signature->status }}</strong><br>
                        Issued: {{ $application->signature->issued_at?->format('M d, Y H:i') }}<br>
                        @if($application->signature->expires_at)
                            Expires (1-Year Validity): <strong>{{ $application->signature->expires_at->format('M d, Y H:i') }}</strong>
                        @endif
                    </p>
                    <a href="{{ route('documents.verify', ['maskedUid' => $application->signature->masked_uid]) }}"
                       target="_blank"
                       class="inline-block mt-3 text-xs font-semibold text-emerald-700 underline">
                        Open Public Verification Page &rarr;
                    </a>
                </div>
            @endif
        </div>

        {{-- Right Column: Workflow Actions & Audit Trail --}}
        <div class="space-y-6">
            @php($actor = auth()->user())
            @php($isSuperadmin = $actor && $actor->role === 'superadmin')

            {{-- 1. Mark as Received: hidden once received, approved, or rejected --}}
            @if($application->status === 'pending')
                <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900 mb-2">1. Mark as Received</h2>
                    <p class="text-xs text-slate-500 mb-4">Available to Admin &amp; Superadmin. Notifies the applicant that their documents are received.</p>

                    <form action="{{ route('admin.applications.receive', $application) }}" method="POST" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reason / Remarks *</label>
                            <textarea name="reason" rows="3" required
                                      placeholder="e.g., All required documents verified complete."
                                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                        </div>
                        <button type="submit"
                                class="w-full bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold py-2.5 rounded-lg transition">
                            Mark as Received
                        </button>
                    </form>
                </div>
            @endif

            {{-- 2. Final Decision (Superadmin): hidden once approved --}}
            @if($isSuperadmin && $application->status !== 'approved')
                <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
                    <h2 class="text-base font-semibold text-slate-900 mb-2">2. Final Decision (Superadmin)</h2>
                    <p class="text-xs text-slate-500 mb-4">Approving automatically generates the signed Acceptance Letter PDF (1-year validity) and emails it.</p>

                    <form action="{{ route('admin.applications.review', $application) }}" method="POST" class="space-y-3">
                        @csrf
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Decision *</label>
                            <select name="status" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                                @if($application->status === 'pending')
                                    <option value="received" @selected(old('status') === 'received')>Received (Hold)</option>
                                @endif
                                <option value="approved" @selected(old('status', 'approved') === 'approved')>Approve &amp; Send Acceptance Letter</option>
                                <option value="rejected" @selected(old('status') === 'rejected')>Reject Application</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-700 mb-1">Reason / Remarks *</label>
                            <textarea name="reason" rows="3" required
                                      placeholder="Explain the decision (included in the applicant email)..."
                                      class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">{{ old('reason') }}</textarea>
                        </div>

                        <div class="rounded-lg border border-slate-200 bg-slate-50 p-3 space-y-2.5">
                            <div class="text-xs font-semibold text-slate-800">Authorized Signatory (Scrambled on Letter)</div>

                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Signatory Name *</label>
                                <input type="text" id="signerNameInput" name="signer_name"
                                       value="{{ old('signer_name', auth()->user()?->name ?? 'Authorized Signatory') }}"
                                       maxlength="120" required
                                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                            </div>

                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Title / Role *</label>
                                <input type="text" id="signerTitleInput" name="signer_title"
                                       value="{{ old('signer_title', 'Operations Director') }}"
                                       maxlength="120" required
                                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                            </div>

                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Scramble Style</label>
                                <select id="signerStyleSelect" name="signer_style" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm">
                                    <option value="scribble" @selected(old('signer_style', 'scribble') === 'scribble')>Jittered Name + Scribble Overlay</option>
                                    <option value="hash_scramble" @selected(old('signer_style') === 'hash_scramble')>Scrambled Hash Signature</option>
                                    <option value="stamp_image" @selected(old('signer_style') === 'stamp_image')>Jittered Name + Uploaded Stamp</option>
                                </select>
                            </div>

                            <div class="rounded border border-slate-200 bg-white px-3 py-2">
                                <div class="text-[10px] uppercase tracking-wider text-slate-400 mb-1">Live Scrambled Preview</div>
                                <div id="signerScramblePreview" class="italic font-serif font-bold text-base text-slate-900 tracking-wide"></div>
                                <div id="signerScrambleMeta" class="font-mono text-[10px] text-slate-500 mt-0.5"></div>
                            </div>
                        </div>

                        <button type="submit"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold py-2.5 rounded-lg transition">
                            Submit Decision
                        </button>
                    </form>
                </div>
            @elseif($application->status === 'approved')
                <div class="bg-emerald-50 rounded-xl border border-emerald-200 p-4 text-xs text-emerald-900">
                    <strong>Approved &amp; Issued:</strong> Applicant has already been notified.
                    @if($application->signature?->expires_at)
                        Acceptance letter valid until <strong>{{ $application->signature->expires_at->format('M d, Y') }}</strong>.
                    @endif
                </div>
            @endif

            {{-- Audit Trail --}}
            <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm text-xs text-slate-600 space-y-2">
                <h2 class="text-sm font-semibold text-slate-900 mb-2">Audit Trail</h2>
                <div><strong>Last Remark:</strong> {{ $application->admin_reason ?? 'None yet' }}</div>
                <div><strong>Received By:</strong> {{ $application->receiver?->name ?? 'Pending' }} {{ $application->received_at ? '(' . $application->received_at->format('M d, Y H:i') . ')' : '' }}</div>
                <div><strong>Reviewed By:</strong> {{ $application->reviewer?->name ?? 'Pending' }} {{ $application->reviewed_at ? '(' . $application->reviewed_at->format('M d, Y H:i') . ')' : '' }}</div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(() => {
    const nameInput = document.getElementById('signerNameInput');
    const titleInput = document.getElementById('signerTitleInput');
    const styleSelect = document.getElementById('signerStyleSelect');
    const previewEl = document.getElementById('signerScramblePreview');
    const metaEl = document.getElementById('signerScrambleMeta');

    if (!nameInput || !titleInput || !styleSelect || !previewEl || !metaEl) return;

    const renderPreview = () => {
        const name = (nameInput.value || 'Authorized Signatory').trim();
        const title = (titleInput.value || 'Management').trim();
        const style = styleSelect.value;

        const chars = Array.from(name);
        if (style === 'hash_scramble') {
            const reversed = chars.slice().reverse().join('');
            const token = name
                .toUpperCase()
                .replace(/[^A-Z0-9]/g, '')
                .split('')
                .sort((a, b) => a.charCodeAt(0) - b.charCodeAt(0))
                .join('')
                .slice(0, 12);
            previewEl.textContent = `${token || 'SIG'}~${reversed.slice(0, 8)}`;
        } else {
            previewEl.innerHTML = chars.map((ch, i) => {
                const dy = ((i % 2 === 0 ? -1 : 1) * ((i % 3) + 1));
                const safe = ch === ' ' ? '&nbsp;' : ch.replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
                return `<span style="display:inline-block;position:relative;top:${dy}px;">${safe}</span>`;
            }).join('');
        }

        metaEl.textContent = `${name} · ${title} (${style})`;
    };

    nameInput.addEventListener('input', renderPreview);
    titleInput.addEventListener('input', renderPreview);
    styleSelect.addEventListener('change', renderPreview);
    renderPreview();
})();
</script>
@endpush
@endsection