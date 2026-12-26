@extends('layouts.app')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">Job Applications</h1>
            <p class="text-sm text-slate-500">Review incoming applications, mark as received, approve/reject, or track applicant offer responses.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button"
                    id="refreshApplicationsBtn"
                    onclick="(() => { const icon = this.querySelector('i'); if (icon) icon.classList.add('fa-spin'); this.disabled = true; window.location.reload(); })()"
                    class="inline-flex items-center gap-1.5 bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-sm font-semibold px-3.5 py-2 rounded-lg shadow-sm transition cursor-pointer"
                    aria-label="Refresh applications">
                <i class="fa-solid fa-rotate-right text-xs"></i>
                <span>Refresh</span>
            </button>
            <a href="{{ route('careers.apply') }}" target="_blank" rel="noopener noreferrer"
               class="bg-slate-900 hover:bg-slate-800 text-white text-sm font-semibold px-4 py-2 rounded-lg">
                Open Public Apply Form &rarr;
            </a>
        </div>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                <tr>
                    <th class="px-4 py-3 font-semibold">UID</th>
                    <th class="px-4 py-3 font-semibold">Applicant</th>
                    <th class="px-4 py-3 font-semibold">Position</th>
                    <th class="px-4 py-3 font-semibold">Status</th>
                    <th class="px-4 py-3 font-semibold">Submitted</th>
                    <th class="px-4 py-3 font-semibold text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($applications as $app)
                    @php
                        $badgeClass = match($app->status) {
                            'offer_accepted' => 'bg-emerald-100 text-emerald-800',
                            'offer_rejected' => 'bg-rose-100 text-rose-800',
                            'approved'       => 'bg-teal-100 text-teal-800',
                            'rejected'       => 'bg-rose-100 text-rose-800',
                            'received'       => 'bg-blue-100 text-blue-800',
                            default          => 'bg-amber-100 text-amber-800',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-mono text-xs text-slate-700">{{ $app->application_uid }}</td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-900">{{ $app->full_name }}</div>
                            <div class="text-xs text-slate-500">{{ $app->email }} &middot; {{ $app->phone }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">{{ $app->position_applied }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase {{ $badgeClass }}">
                                {{ str_replace('_', ' ', $app->status) }}
                            </span>
                            @if($app->offer_responded_at)
                                <div class="text-[11px] text-slate-500 mt-1">
                                    Responded {{ $app->offer_responded_at->format('M d, Y') }}
                                </div>
                            @elseif($app->signature?->expires_at)
                                <div class="text-[11px] text-slate-500 mt-1">
                                    Exp: {{ $app->signature->expires_at->format('M d, Y') }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-slate-500 text-xs">{{ $app->created_at->format('M d, Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.applications.show', $app) }}"
                               class="text-indigo-600 hover:text-indigo-800 font-semibold text-xs">
                                Review &rarr;
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-slate-500">No applications submitted yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $applications->links() }}
    </div>
</div>
@endsection