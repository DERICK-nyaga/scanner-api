<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respond to Job Offer</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen flex items-center justify-center px-4 py-12">
    <div class="w-full max-w-lg bg-white rounded-2xl border border-slate-200 shadow-sm p-8">
        <h1 class="text-xl font-bold text-slate-900">Job Offer Response</h1>
        <p class="text-sm text-slate-500 mt-1">
            {{ $application->position_applied }} &middot; UID: <code class="font-mono">{{ $application->application_uid }}</code>
        </p>

        @if(session('success'))
            <div class="mt-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="mt-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-sm">
                {{ session('error') }}
            </div>
        @endif

        @if(in_array($application->offer_response, ['offer_accepted', 'offer_rejected'], true))
            @php
                $respondedAt = $application->offer_responded_at instanceof \Carbon\CarbonInterface
                    ? $application->offer_responded_at
                    : ($application->offer_responded_at ? \Illuminate\Support\Carbon::parse($application->offer_responded_at) : null);
            @endphp
            <div class="mt-5 p-4 rounded-xl bg-slate-50 border border-slate-200 text-sm">
                Recorded status: <strong class="uppercase">{{ str_replace('_', ' ', $application->offer_response) }}</strong>
                <div class="text-xs text-amber-700 mt-1">This response link is now deactivated.</div>
                @if($respondedAt)
                    <div class="text-xs text-slate-500 mt-1">{{ $respondedAt->format('M d, Y H:i') }}</div>
                @endif
                @if($application->offer_response_note)
                    <div class="text-xs text-slate-600 mt-2">Note: {{ $application->offer_response_note }}</div>
                @endif
            </div>
        @elseif($isExpired)
            @php
                $expiryDisplay = $expiresAt instanceof \Carbon\CarbonInterface
                    ? $expiresAt
                    : \Illuminate\Support\Carbon::parse($expiresAt);
            @endphp
            <div class="mt-5 p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-900">
                This offer expired on <strong>{{ $expiryDisplay->format('F d, Y') }}</strong>. Please resubmit via
                <a href="{{ route('careers.apply') }}" class="underline font-semibold">Careers Portal</a>.
            </div>
        @else
            <form action="{{ $submitUrl }}" method="POST" class="mt-5 space-y-4">
                @csrf
                <p class="text-sm text-slate-700">
                    You are about to mark this offer as
                    <strong class="{{ $decision === 'accept' ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $decision === 'accept' ? 'OFFER ACCEPTED' : 'OFFER REJECTED' }}
                    </strong>.
                </p>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Optional Note / Remarks</label>
                    <textarea name="note" rows="3" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                              placeholder="Start date confirmation or brief note..."></textarea>
                </div>
                <button type="submit"
                        class="w-full py-2.5 rounded-lg text-white text-sm font-semibold {{ $decision === 'accept' ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-rose-600 hover:bg-rose-700' }}">
                    Confirm {{ $decision === 'accept' ? 'Accept Offer' : 'Reject Offer' }}
                </button>
            </form>
        @endif
    </div>
</body>
</html>