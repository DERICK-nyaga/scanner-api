<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Official Document</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-xl bg-white rounded-2xl shadow-sm border border-slate-200 p-8">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Document Verification Portal</h1>
            <p class="text-sm text-slate-500 mt-1">Enter a Signature UID (e.g., <code>SIG-2026-XXXXXXXX</code>) or masked verification code to confirm an official acceptance letter.</p>
        </div>

        <form action="{{ route('documents.verify') }}" method="GET" class="flex gap-2 mb-4">
            <input type="text" name="code" value="{{ $code ?? '' }}" required
                   placeholder="Enter Signature UID or verification code"
                   class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono">
            <button type="submit"
                    class="bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold px-5 py-2 rounded-lg transition">
                Verify
            </button>
        </form>

        @if(!empty($code) && $record)
            @php
                $issuedAt = $record->issued_at ?? now();
                $expiresAt = $record->expires_at ?? $issuedAt->copy()->addYear();
                $expiresIso = $expiresAt->toIso8601String();
            @endphp
            <div id="liveExpiryBanner"
                 data-expires-at="{{ $expiresIso }}"
                 data-revoked="{{ $record->status === 'revoked' ? '1' : '0' }}"
                 class="mb-6 rounded-xl border px-4 py-3 text-xs font-medium flex items-center justify-between gap-3 bg-slate-50 border-slate-200 text-slate-700">
                <span id="liveExpiryStatus">Checking real-time hash validity...</span>
                <span id="liveExpiryCountdown" class="font-mono font-semibold whitespace-nowrap"></span>
            </div>
        @endif

        @if(!empty($code))
            @if($record && $record->status === 'valid')
                @php
                    $issuedAt = $record->issued_at ?? now();
                    $expiresAt = $record->expires_at ?? $issuedAt->copy()->addYear();
                    $isExpired = now()->greaterThanOrEqualTo($expiresAt);
                @endphp

                <div class="rounded-xl border {{ $isExpired ? 'border-rose-200 bg-rose-50' : 'border-emerald-200 bg-emerald-50' }} p-5 text-sm">
                    @if($isExpired)
                        <div class="flex items-center gap-2 text-rose-800 font-bold text-base mb-3">
                            <span>&#9888;</span> Hash &amp; Acceptance Letter Expired
                        </div>
                    @else
                        <div class="flex items-center gap-2 text-emerald-800 font-bold text-base mb-3">
                            <span>&#10003;</span> Valid &amp; Authentic Document
                        </div>
                    @endif

                    <dl class="space-y-1.5 {{ $isExpired ? 'text-rose-900' : 'text-emerald-900' }}">
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Signature UID</dt>
                            <dd class="font-mono font-semibold">{{ $record->signature_uid }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Document Type</dt>
                            <dd class="font-medium capitalize">{{ str_replace('_', ' ', $record->document_type) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Recipient</dt>
                            <dd class="font-semibold">{{ $record->recipient_name }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">ID (Masked)</dt>
                            <dd class="font-mono">{{ $record->recipient_id_masked }}</dd>
                        </div>
                        <div class="flex justify-between gap-4">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Authorized Signatory</dt>
                            <dd class="font-semibold text-right">
                                @if(!empty($signatureVerified) && $record->signer_name)
                                    {{ $record->signer_name }}
                                    @if($record->signer_title)
                                        <span class="block text-xs font-normal opacity-80">{{ $record->signer_title }}</span>
                                    @endif
                                @else
                                    <span class="text-amber-700 font-mono text-xs">Unverified / Missing Hash</span>
                                @endif
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Issued On</dt>
                            <dd>{{ $issuedAt->format('F d, Y H:i') }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }}">Expires On (1 Year)</dt>
                            <dd class="font-semibold">{{ $expiresAt->format('F d, Y H:i') }}</dd>
                        </div>

                        <div class="pt-2 border-t {{ $isExpired ? 'border-rose-200' : 'border-emerald-200' }}">
                            <div class="flex items-center justify-between mb-1">
                                <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }} text-xs font-semibold">
                                    HMAC-SHA256 Signature
                                </dt>
                                @if(!empty($signatureVerified))
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-emerald-200/80 text-emerald-900">
                                        HMAC Verified
                                    </span>
                                @else
                                    <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-amber-200/80 text-amber-900">
                                        HMAC Mismatch / Missing
                                    </span>
                                @endif
                            </div>
                            <dd class="font-mono text-xs break-all select-all bg-white/70 rounded px-2.5 py-1.5 border border-black/10">
                                {{ $record->signer_hash ?? 'Not recorded' }}
                            </dd>
                        </div>

                        <div class="pt-2 border-t {{ $isExpired ? 'border-rose-200' : 'border-emerald-200' }}">
                            <dt class="{{ $isExpired ? 'text-rose-700' : 'text-emerald-700' }} text-xs">Document SHA-256 Hash</dt>
                            <dd class="font-mono text-xs break-all">{{ $record->document_hash }}</dd>
                        </div>
                    </dl>

                    @if($isExpired)
                        <div class="mt-4 rounded-lg border border-rose-300 bg-white/80 p-3 text-xs text-rose-900">
                            <strong>Expired:</strong> This verification hash is past its 1-year validity period. Please resubmit updated details via
                            <a href="{{ route('careers.apply') }}" class="underline font-semibold">Careers Application Portal</a>.
                        </div>
                    @endif
                </div>
            @elseif($record && $record->status === 'revoked')
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
                    <div class="font-bold text-base mb-1">Document Revoked</div>
                    <p>Signature UID <code class="font-mono">{{ $record->signature_uid }}</code> exists in our registry but has been marked as <strong>revoked</strong>.</p>
                </div>
            @else
                <div class="rounded-xl border border-rose-200 bg-rose-50 p-5 text-sm text-rose-900">
                    <div class="font-bold text-base mb-1">No Matching Record Found</div>
                    <p>We could not verify <code class="font-mono">{{ $code }}</code>. Please double-check the code printed on the letter.</p>
                </div>
            @endif
        @endif
    </div>

    <script>
        (() => {
            const banner = document.getElementById('liveExpiryBanner');
            if (!banner) return;

            const statusEl = document.getElementById('liveExpiryStatus');
            const countdownEl = document.getElementById('liveExpiryCountdown');
            const expiresMs = Date.parse(banner.dataset.expiresAt || '');
            const isRevoked = banner.dataset.revoked === '1';

            if (Number.isNaN(expiresMs)) return;

            const setClasses = (classes) => {
                banner.className = 'mb-6 rounded-xl border px-4 py-3 text-xs font-medium flex items-center justify-between gap-3 ' + classes;
            };

            const tick = () => {
                if (isRevoked) {
                    setClasses('bg-amber-50 border-amber-200 text-amber-900');
                    statusEl.textContent = 'Hash is revoked and no longer valid.';
                    countdownEl.textContent = 'REVOKED';
                    return;
                }

                const diffMs = expiresMs - Date.now();
                if (diffMs <= 0) {
                    setClasses('bg-rose-50 border-rose-200 text-rose-900');
                    statusEl.textContent = 'Hash expired — this acceptance letter requires renewal.';
                    countdownEl.textContent = 'EXPIRED';
                    return;
                }

                const totalSeconds = Math.floor(diffMs / 1000);
                const days = Math.floor(totalSeconds / 86400);
                const hours = Math.floor((totalSeconds % 86400) / 3600);
                const minutes = Math.floor((totalSeconds % 3600) / 60);
                const seconds = totalSeconds % 60;

                if (days <= 45) {
                    setClasses('bg-amber-50 border-amber-200 text-amber-900');
                    statusEl.textContent = 'Expiration approaching — please resubmit updated details soon.';
                } else {
                    setClasses('bg-emerald-50 border-emerald-200 text-emerald-900');
                    statusEl.textContent = 'Hash active (1-year validity).';
                }

                countdownEl.textContent = `${days}d ${String(hours).padStart(2, '0')}h ${String(minutes).padStart(2, '0')}m ${String(seconds).padStart(2, '0')}s left`;
            };

            tick();
            setInterval(tick, 1000);
        })();
    </script>
</body>
</html>