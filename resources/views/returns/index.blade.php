@extends('layouts.app')

@section('title', 'PickUp Hub | Reverse Logistics & Returns')

@section('content')
@php
    $currentOperator = request()->user();
    $isAdminAccount = isset($isAdminAccount)
        ? (bool) $isAdminAccount
        : ($currentOperator && in_array($currentOperator->role, ['admin', 'superadmin'], true));

    if (! isset($currentStationId)) {
        $currentStationId = null;
        if (! $isAdminAccount && $currentOperator) {
            if ($currentOperator instanceof \App\Models\Station) {
                $currentStationId = (int) $currentOperator->id;
            } elseif (! empty($currentOperator->current_station_id)) {
                $currentStationId = (int) $currentOperator->current_station_id;
            }
        }
    }

    $pollRouteUrl = \Illuminate\Support\Facades\Route::has('returns.poll')
        ? route('returns.poll')
        : route('admin.returns.poll');
@endphp
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 sm:p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div class="w-full sm:w-auto">
            <span class="bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Reverse Logistics</span>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 mt-1.5 flex items-start sm:items-center gap-2">
                <i class="fa-solid fa-rotate-left text-rose-600 mt-1 sm:mt-0 shrink-0"></i>
                <span>Jumia Returned Packages &amp; OTP Handover</span>
            </h1>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">Select scanned return packages, then assign agent pickup details and verify handover via OTP.</p>
        </div>
        <div class="w-full sm:w-auto shrink-0 flex flex-wrap items-center gap-2">
            <span id="live-poll-indicator" class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 border border-emerald-200 px-3 py-2 text-[11px] font-semibold text-emerald-700">
                <span id="live-poll-dot" class="h-2 w-2 rounded-full bg-emerald-500 animate-pulse"></span>
                <span id="live-poll-text">Live · 3s</span>
            </span>
            <a href="{{ route('dashboard.index') }}" class="w-full sm:w-auto justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-4 py-2.5 sm:py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <div id="return-send-alert" class="hidden rounded-xl border px-4 py-3 text-xs sm:text-sm font-medium" role="status"></div>

    <!-- MAIN DATA CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-col lg:flex-row lg:justify-between lg:items-center gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-boxes-packing text-indigo-600 shrink-0"></i>
                    <span>Scanned Return Packages</span>
                </h3>
                <span id="total-return-packages-badge" class="bg-rose-50 text-rose-700 text-xs font-semibold px-2.5 py-1 rounded-full border border-rose-200">
                    {{ $returns->count() }} Total Packages
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 sm:gap-3">
                @if($isAdminAccount)
                    <label class="inline-flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs font-semibold text-amber-800 cursor-pointer" title="Permits selecting multiple stations only when they share the same linehaul">
                        <input type="checkbox" id="admin-mass-assign-toggle" class="h-3.5 w-3.5 rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span>Admin multi-station mass assign (same linehaul)</span>
                    </label>
                @endif
                <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 py-1">
                    <input type="checkbox" id="select-all-return-packages" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                    <span>Select all pending</span>
                </label>
                <button type="button" id="verify-selected-returns" disabled class="w-full sm:w-auto justify-center inline-flex items-center rounded-xl bg-indigo-600 px-4 py-2.5 sm:py-2 text-xs font-semibold text-white transition enabled:hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50">
                    Verify &amp; Send Selected (<span id="selected-return-count">0</span>)
                </button>
            </div>
        </div>

        <!-- SEARCH & FILTER BAR -->
        <div class="px-4 sm:px-6 py-3.5 bg-slate-50/70 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="relative w-full sm:max-w-xs">
                <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                <input id="return-search-input" type="search" placeholder="Search tracking #, station, linehaul, agent..." class="w-full pl-9 pr-3 py-2 rounded-xl border border-slate-300 bg-white text-sm sm:text-xs text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>

            <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter return packages">
                <button type="button" data-return-filter="all" class="return-filter-btn rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition">
                    All
                </button>
                <button type="button" data-return-filter="pending" class="return-filter-btn rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                    Pending Send
                </button>
                <button type="button" data-return-filter="sent" class="return-filter-btn rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                    Sent
                </button>
                <button type="button" data-return-filter="awaiting-otp" class="return-filter-btn rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                    Awaiting OTP
                </button>
                <button type="button" data-return-filter="verified" class="return-filter-btn rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition">
                    Verified
                </button>
            </div>
        </div>

        <!-- MOBILE CARD LIST (Visible below md breakpoint) -->
        <div id="returns-mobile-list" class="divide-y divide-slate-100 md:hidden">
            @forelse($returns as $ret)
            @php
                $sendState = $ret->report_sent_at ? 'sent' : 'pending';
                $stationName = $ret->station?->name ?? ($ret->station_id ? "Station #{$ret->station_id}" : 'Unassigned');
                $stationKey = strtolower(trim($stationName));
                $linehaulId = trim((string) ($ret->linehaul_id ?? ''));
                $linehaulKey = strtoupper($linehaulId);
                $otpVerified = (bool) ($ret->pickup?->otp_verified ?? false);
                $otpAlreadySent = $ret->pickup !== null
                    && ! $otpVerified
                    && ($ret->pickup->otp_sent_at !== null || ! empty($ret->pickup->otp_hash) || ! empty($ret->pickup->otp_code));
                $otpExpired = $ret->pickup !== null
                    && ! $otpVerified
                    && $ret->pickup->otp_expires_at !== null
                    && \Carbon\Carbon::now('Africa/Nairobi')->greaterThan($ret->pickup->otp_expires_at);
                $otpBatchKey = '';
                if ($otpAlreadySent && $ret->pickup) {
                    $otpBatchKey = ! empty($ret->pickup->otp_code)
                        ? sha1(strtolower(trim((string) $ret->pickup->agent_phone)).'|'.$ret->pickup->otp_code.'|'.($ret->pickup->otp_expires_at?->toIso8601String() ?? ''))
                        : 'single-'.$ret->pickup->id;
                }
                $searchBlob = strtolower(implode(' ', array_filter([
                    $ret->tracking_number,
                    $linehaulId,
                    $stationName,
                    $ret->reason,
                    $ret->status,
                    $ret->pickup?->agent_name,
                    $ret->pickup?->agent_phone,
                    $ret->report_recipient,
                ])));
            @endphp
            <div class="p-4 space-y-3 hover:bg-slate-50 transition"
                 data-return-item="{{ $ret->id }}"
                 data-station-id="{{ $ret->station_id ?? '' }}"
                 data-station-name="{{ $stationName }}"
                 data-station-key="{{ $stationKey }}"
                 data-linehaul-id="{{ $linehaulId }}"
                 data-linehaul-key="{{ $linehaulKey }}"
                 data-otp-verified="{{ $otpVerified ? '1' : '0' }}"
                 data-otp-sent="{{ $otpAlreadySent ? '1' : '0' }}"
                 data-otp-expired="{{ $otpExpired ? '1' : '0' }}"
                 data-otp-batch-key="{{ $otpBatchKey }}"
                 data-pickup-id="{{ $ret->pickup?->id ?? '' }}"
                 data-agent-name-attr="{{ $ret->pickup?->agent_name ?? '' }}"
                 data-agent-phone-attr="{{ strtolower(trim((string) ($ret->pickup?->agent_phone ?? ''))) }}"
                 data-send-state="{{ $sendState }}"
                 data-search-text="{{ $searchBlob }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5 min-w-0">
                        <div class="pt-0.5 shrink-0" data-selection-cell>
                            @if($ret->report_sent_at)
                                <input type="checkbox" class="return-package-checkbox h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" data-locked-completed="1" checked disabled aria-label="{{ $ret->tracking_number }} report already sent">
                                <span class="block mt-1 text-[10px] font-semibold uppercase text-emerald-700" data-sent-badge>Sent</span>
                            @elseif($otpVerified || $ret->status === 'Returned to Jumia Network')
                                <input type="checkbox" class="return-package-checkbox h-4 w-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 opacity-50 cursor-not-allowed" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" data-locked-completed="1" disabled aria-label="{{ $ret->tracking_number }} already verified">
                                <span class="block mt-1 text-[10px] font-semibold uppercase text-emerald-700" data-verified-badge>Verified</span>
                            @else
                                <input type="checkbox" class="return-package-checkbox h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" aria-label="Select {{ $ret->tracking_number }}">
                            @endif
                        </div>
                        <div class="min-w-0">
                            <div class="font-mono font-bold text-sm text-slate-900 break-all">{{ $ret->tracking_number }}</div>
                            <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                <span class="inline-flex items-center gap-1 rounded-md bg-indigo-50 border border-indigo-200 px-2 py-0.5 text-[10px] font-semibold text-indigo-700">
                                    <i class="fa-solid fa-location-dot text-[9px]"></i>
                                    <span>{{ $stationName }}</span>
                                </span>
                                @if($linehaulId !== '')
                                    <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 border border-slate-200 px-2 py-0.5 text-[10px] font-mono font-semibold text-slate-700" data-linehaul-badge>
                                        <i class="fa-solid fa-truck text-[9px] text-slate-500"></i>
                                        <span>{{ $linehaulId }}</span>
                                    </span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-500 font-mono mt-1" data-return-date>
                                @if($ret->return_date)
                                    {{ \Carbon\Carbon::parse($ret->return_date)->timezone('Africa/Nairobi')->format('Y-m-d H:i:s') }}
                                @else
                                    —
                                @endif
                            </div>
                        </div>
                    </div>

                    <span data-package-status-badge class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full shrink-0">
                        {{ $ret->status }}
                    </span>
                </div>

                <div class="text-xs text-slate-600 bg-slate-50 p-2.5 rounded-lg border border-slate-100">
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 block mb-0.5">Reason</span>
                    <span data-return-reason>{{ $ret->reason ?? '—' }}</span>
                </div>

                <div class="rounded-xl border border-slate-100 bg-white p-3 space-y-1.5 text-xs" data-pickup-container>
                    <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Agent Pickup Details</div>
                    @if($ret->pickup)
                        <div class="font-medium text-slate-800" data-agent-name>{{ $ret->pickup->agent_name }}</div>
                        <div class="text-[11px] text-slate-500 font-mono" data-agent-phone>{{ $ret->pickup->agent_phone }}</div>
                        @if($otpVerified)
                            <span class="mt-1 inline-block text-[10px] font-semibold uppercase text-emerald-700" data-otp-locked-badge>Handover verified · locked</span>
                        @else
                            @if($otpExpired)
                                <span class="mt-1 inline-block rounded-full bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-900" data-otp-expired-badge>OTP Expired</span>
                            @endif
                            <div class="mt-2 flex flex-wrap items-center gap-2" data-pickup-actions>
                                <button type="button"
                                        class="rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed"
                                        data-verify-return-otp
                                        data-station-key="{{ $stationKey }}"
                                        data-linehaul-key="{{ $linehaulKey }}"
                                        data-pickup-id="{{ $ret->pickup->id }}"
                                        data-returned-package-id="{{ $ret->id }}"
                                        data-station-id-value="{{ $ret->station_id ?? '' }}"
                                        data-station-name-value="{{ $stationName }}"
                                        data-agent-name-value="{{ $ret->pickup->agent_name }}"
                                        data-agent-phone-value="{{ $ret->pickup->agent_phone }}"
                                        data-otp-expired-value="{{ $otpExpired ? '1' : '0' }}">
                                    Verify OTP
                                </button>
                                <button type="button"
                                        class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100"
                                        data-edit-return-pickup
                                        data-pickup-id="{{ $ret->pickup->id }}"
                                        data-returned-package-id="{{ $ret->id }}"
                                        data-agent-name-value="{{ $ret->pickup->agent_name }}"
                                        data-agent-phone-value="{{ $ret->pickup->agent_phone }}"
                                        data-agent-id-details-value="{{ $ret->pickup->agent_id_details }}">
                                    Edit pickup details
                                </button>
                            </div>
                        @endif
                    @else
                        <span class="text-slate-400 italic block">Pending Handover Assignment</span>
                        <button type="button"
                                class="mt-1.5 inline-block rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-40 disabled:cursor-not-allowed"
                                data-create-return-pickup
                                data-station-key="{{ $stationKey }}"
                                data-linehaul-key="{{ $linehaulKey }}"
                                data-returned-package-id="{{ $ret->id }}">
                            Assign pickup details
                        </button>
                    @endif
                </div>

                <div class="flex items-center justify-between gap-2 pt-1 text-xs" data-report-recipient-cell>
                    <span class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 shrink-0">Report Sent To</span>
                    <div class="text-right">
                        @if($ret->report_sent_at)
                            <div class="font-medium text-slate-800">{{ $ret->report_recipient }}</div>
                            <div class="text-[11px] text-slate-500">{{ ucfirst($ret->report_channel) }} · {{ $ret->report_sent_at->timezone('Africa/Nairobi')->format('Y-m-d H:i') }}</div>
                        @else
                            <span class="text-slate-400 italic">Not sent</span>
                        @endif
                    </div>
                </div>
            </div>
            @empty
            <div id="mobile-empty-initial-state" class="p-10 text-center text-xs text-slate-400 italic">
                No scanned return packages are available for this station.
            </div>
            @endforelse
            <div id="mobile-empty-filter-state" class="hidden p-10 text-center text-xs text-slate-400 italic">
                No return packages match your current search or filter.
            </div>
        </div>

        <!-- DESKTOP TABLE (Visible on md and larger) -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4">Select</th>
                        <th class="p-4">Tracking #</th>
                        <th class="p-4">Station / Linehaul</th>
                        <th class="p-4">Return Date (EAT)</th>
                        <th class="p-4">Reason</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Agent Pickup Details</th>
                        <th class="p-4">Report Sent To</th>
                    </tr>
                </thead>
                <tbody id="returns-desktop-tbody" class="divide-y divide-slate-100 text-slate-700">
                    @forelse($returns as $ret)
                    @php
                        $sendState = $ret->report_sent_at ? 'sent' : 'pending';
                        $stationName = $ret->station?->name ?? ($ret->station_id ? "Station #{$ret->station_id}" : 'Unassigned');
                        $stationKey = strtolower(trim($stationName));
                        $linehaulId = trim((string) ($ret->linehaul_id ?? ''));
                        $linehaulKey = strtoupper($linehaulId);
                        $otpVerified = (bool) ($ret->pickup?->otp_verified ?? false);
                        $otpAlreadySent = $ret->pickup !== null
                            && ! $otpVerified
                            && ($ret->pickup->otp_sent_at !== null || ! empty($ret->pickup->otp_hash) || ! empty($ret->pickup->otp_code));
                        $otpExpired = $ret->pickup !== null
                            && ! $otpVerified
                            && $ret->pickup->otp_expires_at !== null
                            && \Carbon\Carbon::now('Africa/Nairobi')->greaterThan($ret->pickup->otp_expires_at);
                        $otpBatchKey = '';
                        if ($otpAlreadySent && $ret->pickup) {
                            $otpBatchKey = ! empty($ret->pickup->otp_code)
                                ? sha1(strtolower(trim((string) $ret->pickup->agent_phone)).'|'.$ret->pickup->otp_code.'|'.($ret->pickup->otp_expires_at?->toIso8601String() ?? ''))
                                : 'single-'.$ret->pickup->id;
                        }
                        $searchBlob = strtolower(implode(' ', array_filter([
                            $ret->tracking_number,
                            $linehaulId,
                            $stationName,
                            $ret->reason,
                            $ret->status,
                            $ret->pickup?->agent_name,
                            $ret->pickup?->agent_phone,
                            $ret->report_recipient,
                        ])));
                    @endphp
                    <tr class="hover:bg-slate-50 transition"
                        data-return-item="{{ $ret->id }}"
                        data-station-id="{{ $ret->station_id ?? '' }}"
                        data-station-name="{{ $stationName }}"
                        data-station-key="{{ $stationKey }}"
                        data-linehaul-id="{{ $linehaulId }}"
                        data-linehaul-key="{{ $linehaulKey }}"
                        data-otp-verified="{{ $otpVerified ? '1' : '0' }}"
                        data-otp-sent="{{ $otpAlreadySent ? '1' : '0' }}"
                        data-otp-expired="{{ $otpExpired ? '1' : '0' }}"
                        data-otp-batch-key="{{ $otpBatchKey }}"
                        data-pickup-id="{{ $ret->pickup?->id ?? '' }}"
                        data-agent-name-attr="{{ $ret->pickup?->agent_name ?? '' }}"
                        data-agent-phone-attr="{{ strtolower(trim((string) ($ret->pickup?->agent_phone ?? ''))) }}"
                        data-send-state="{{ $sendState }}"
                        data-search-text="{{ $searchBlob }}">
                        <td class="p-4" data-selection-cell>
                            @if($ret->report_sent_at)
                                <input type="checkbox" class="return-package-checkbox rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" data-locked-completed="1" checked disabled aria-label="{{ $ret->tracking_number }} report already sent">
                                <span class="block mt-1 text-[10px] font-semibold uppercase text-emerald-700" data-sent-badge>Sent</span>
                            @elseif($otpVerified || $ret->status === 'Returned to Jumia Network')
                                <input type="checkbox" class="return-package-checkbox rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 opacity-50 cursor-not-allowed" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" data-locked-completed="1" disabled aria-label="{{ $ret->tracking_number }} already verified">
                                <span class="block mt-1 text-[10px] font-semibold uppercase text-emerald-700" data-verified-badge>Verified</span>
                            @else
                                <input type="checkbox" class="return-package-checkbox rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" value="{{ $ret->id }}" data-station-id="{{ $ret->station_id ?? '' }}" data-station-key="{{ $stationKey }}" data-linehaul-key="{{ $linehaulKey }}" aria-label="Select {{ $ret->tracking_number }}">
                            @endif
                        </td>
                        <td class="p-4 font-mono font-bold text-slate-900 whitespace-nowrap">{{ $ret->tracking_number }}</td>
                        <td class="p-4 whitespace-nowrap">
                            <div class="flex flex-col items-start gap-1">
                                <span class="inline-flex items-center gap-1 rounded-md bg-indigo-50 border border-indigo-200 px-2.5 py-1 text-[11px] font-semibold text-indigo-700">
                                    <i class="fa-solid fa-location-dot text-[10px]"></i>
                                    <span>{{ $stationName }}</span>
                                </span>
                                @if($linehaulId !== '')
                                    <span class="inline-flex items-center gap-1 rounded-md bg-slate-100 border border-slate-200 px-2 py-0.5 text-[10px] font-mono font-semibold text-slate-600" data-linehaul-badge>
                                        <i class="fa-solid fa-truck text-[9px] text-slate-400"></i>
                                        <span>{{ $linehaulId }}</span>
                                    </span>
                                @endif
                            </div>
                        </td>
                        <td class="p-4 text-slate-500 font-mono whitespace-nowrap" data-return-date>
                            @if($ret->return_date)
                                {{ \Carbon\Carbon::parse($ret->return_date)->timezone('Africa/Nairobi')->format('Y-m-d H:i:s') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="p-4 text-slate-600" data-return-reason>{{ $ret->reason ?? '—' }}</td>
                        <td class="p-4 whitespace-nowrap">
                            <span data-package-status-badge class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full">
                                {{ $ret->status }}
                            </span>
                        </td>
                        <td class="p-4" data-pickup-container>
                            @if($ret->pickup)
                                <div class="font-medium text-slate-800" data-agent-name>{{ $ret->pickup->agent_name }}</div>
                                <div class="text-[11px] text-slate-400 font-mono" data-agent-phone>{{ $ret->pickup->agent_phone }}</div>
                                @if($otpVerified)
                                    <span class="mt-1 inline-block text-[10px] font-semibold uppercase text-emerald-700" data-otp-locked-badge>Handover verified · locked</span>
                                @else
                                    @if($otpExpired)
                                        <span class="mt-1 inline-block rounded-full bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-900" data-otp-expired-badge>OTP Expired</span>
                                    @endif
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5" data-pickup-actions>
                                        <button type="button"
                                                class="rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[10px] font-semibold text-white hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed"
                                                data-verify-return-otp
                                                data-station-key="{{ $stationKey }}"
                                                data-linehaul-key="{{ $linehaulKey }}"
                                                data-pickup-id="{{ $ret->pickup->id }}"
                                                data-returned-package-id="{{ $ret->id }}"
                                                data-station-id-value="{{ $ret->station_id ?? '' }}"
                                                data-station-name-value="{{ $stationName }}"
                                                data-agent-name-value="{{ $ret->pickup->agent_name }}"
                                                data-agent-phone-value="{{ $ret->pickup->agent_phone }}"
                                                data-otp-expired-value="{{ $otpExpired ? '1' : '0' }}">
                                            Verify OTP
                                        </button>
                                        <button type="button"
                                                class="rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100"
                                                data-edit-return-pickup
                                                data-pickup-id="{{ $ret->pickup->id }}"
                                                data-returned-package-id="{{ $ret->id }}"
                                                data-agent-name-value="{{ $ret->pickup->agent_name }}"
                                                data-agent-phone-value="{{ $ret->pickup->agent_phone }}"
                                                data-agent-id-details-value="{{ $ret->pickup->agent_id_details }}">
                                            Edit pickup details
                                        </button>
                                    </div>
                                @endif
                            @else
                                <span class="text-slate-400 italic">Pending Handover Assignment</span>
                                <button type="button"
                                        class="mt-2 block rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-40 disabled:cursor-not-allowed"
                                        data-create-return-pickup
                                        data-station-key="{{ $stationKey }}"
                                        data-linehaul-key="{{ $linehaulKey }}"
                                        data-returned-package-id="{{ $ret->id }}">
                                    Assign pickup details
                                </button>
                            @endif
                        </td>
                        <td class="p-4" data-report-recipient-cell>
                            @if($ret->report_sent_at)
                                <div class="font-medium text-slate-800">{{ $ret->report_recipient }}</div>
                                <div class="text-[11px] text-slate-500">{{ ucfirst($ret->report_channel) }} · {{ $ret->report_sent_at->timezone('Africa/Nairobi')->format('Y-m-d H:i') }}</div>
                            @else
                                <span class="text-slate-400 italic">Not sent</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr id="desktop-empty-initial-state">
                        <td colspan="8" class="p-12 text-center text-slate-400 italic">
                            No scanned return packages are available for this station.
                        </td>
                    </tr>
                    @endforelse
                    <tr id="desktop-empty-filter-state" class="hidden">
                        <td colspan="8" class="p-12 text-center text-slate-400 italic">
                            No return packages match your current search or filter.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- MANAGER CONTACT MODAL -->
<div id="return-contact-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/60 p-3 sm:p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="return-contact-title">
    <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-4 sm:p-5">
            <div>
                <h2 id="return-contact-title" class="text-base font-bold text-slate-900">Send selected package list</h2>
                <p class="mt-1 text-xs text-slate-500">The manager will receive the selected tracking numbers and total count.</p>
            </div>
            <button type="button" id="close-return-contact" class="rounded-lg px-2.5 py-1 text-lg text-slate-500 hover:bg-slate-100" aria-label="Close">&times;</button>
        </div>
        <form id="return-contact-form" class="space-y-4 p-4 sm:p-5">
            <p class="rounded-xl bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-800">Selected packages: <span id="modal-return-count">0</span></p>
            <div>
                <label for="return-manager-contact" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Manager phone or email</label>
                <input id="return-manager-contact" name="contact" type="text" required maxlength="255" autocomplete="email" placeholder="e.g. manager@station.com or +254712345678" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div id="return-contact-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert"></div>
            <div class="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                <button type="button" id="cancel-return-contact" class="w-full sm:w-auto rounded-xl bg-slate-100 px-4 py-3 sm:py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
                <button type="submit" id="send-return-contact" class="w-full sm:w-auto rounded-xl bg-indigo-600 px-4 py-3 sm:py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:cursor-wait disabled:opacity-60">Send Package List</button>
            </div>
        </form>
    </div>
</div>

<!-- PICKUP ASSIGN / EDIT MODAL -->
<div id="return-pickup-edit-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/60 p-3 sm:p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="return-pickup-edit-title">
    <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-4 sm:p-5">
            <div>
                <h2 id="return-pickup-edit-title" class="text-base font-bold text-slate-900">Assign pickup details</h2>
                <p id="return-pickup-edit-subtitle" class="mt-1 text-xs text-slate-500">Details can only be changed before the handover OTP is verified. Changing the phone or email sends a replacement OTP.</p>
            </div>
            <button type="button" id="close-return-pickup-edit" class="rounded-lg px-2.5 py-1 text-lg text-slate-500 hover:bg-slate-100" aria-label="Close">&times;</button>
        </div>
        <form id="return-pickup-edit-form" class="space-y-4 p-4 sm:p-5">
            <input type="hidden" id="return-pickup-edit-id">
            <p id="return-pickup-selected-banner" class="hidden rounded-xl bg-indigo-50 px-3 py-2 text-xs sm:text-sm font-semibold text-indigo-800">
                Selected packages: <span id="return-pickup-selected-count">0</span>
            </p>
            <div>
                <label for="return-pickup-agent-name" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent name</label>
                <input id="return-pickup-agent-name" name="agent_name" type="text" required maxlength="255" placeholder="e.g. Jane Mwangi" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div>
                <label for="return-pickup-agent-phone" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent phone or email</label>
                <input id="return-pickup-agent-phone" name="agent_phone" type="text" inputmode="email" required maxlength="255" autocomplete="off" placeholder="e.g. +254712345678 or agent@example.com" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
                <p class="mt-1 text-[11px] text-slate-500">Enter a mobile number (07.../01.../+254...) or an email address to receive the OTP.</p>
            </div>
            <div>
                <label for="return-pickup-agent-id" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Agent ID details</label>
                <input id="return-pickup-agent-id" name="agent_id_details" type="text" required maxlength="255" placeholder="e.g. National ID / Badge Number" class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-200">
            </div>
            <div id="return-pickup-edit-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert"></div>
            <div class="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:justify-end">
                <button type="button" id="cancel-return-pickup-edit" class="w-full sm:w-auto rounded-xl bg-slate-100 px-4 py-3 sm:py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
                <button type="submit" id="save-return-pickup-edit" class="w-full sm:w-auto rounded-xl bg-indigo-600 px-4 py-3 sm:py-2.5 text-sm font-semibold text-white hover:bg-indigo-500 disabled:cursor-wait disabled:opacity-60">Assign agent and send OTP</button>
            </div>
        </form>
    </div>
</div>

<!-- HANDOVER OTP VERIFICATION MODAL -->
<div id="return-otp-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-950/60 p-3 sm:p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="return-otp-title">
    <div class="w-full max-w-md max-h-[90vh] overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl">
        <div class="flex items-start justify-between gap-4 border-b border-slate-100 p-4 sm:p-5">
            <div>
                <h2 id="return-otp-title" class="text-base font-bold text-slate-900">Verify handover OTP</h2>
                <p class="mt-1 text-xs text-slate-500">Enter the OTP sent to <span id="otp-agent-summary" class="font-semibold text-slate-700">the assigned agent</span> <span id="otp-station-summary" class="font-semibold text-indigo-700"></span> to lock this handover.</p>
            </div>
            <button type="button" id="close-return-otp" class="rounded-lg px-2.5 py-1 text-lg text-slate-500 hover:bg-slate-100" aria-label="Close">&times;</button>
        </div>
        <form id="return-otp-form" class="space-y-4 p-4 sm:p-5">
            <input type="hidden" id="return-otp-pickup-id">
            <div id="return-otp-notice" class="hidden rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800" role="status"></div>
            <div id="return-otp-expired-box" class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 space-y-2" role="alert">
                <div class="flex items-start gap-2">
                    <i class="fa-solid fa-clock-rotate-left text-amber-600 mt-0.5 shrink-0"></i>
                    <p id="return-otp-expired-text" class="leading-relaxed font-medium">This handover OTP has expired. Click Resend OTP below to get a fresh code and process the package(s).</p>
                </div>
            </div>
            <div id="return-otp-incomplete-warning" class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 space-y-2" role="alert">
                <div class="flex items-start gap-2">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 shrink-0"></i>
                    <p id="return-otp-incomplete-text" class="leading-relaxed font-medium"></p>
                </div>
                <button type="button" id="select-all-otp-batch-btn" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-amber-500 transition">
                    <i class="fa-solid fa-check-double"></i>
                    <span id="select-all-otp-batch-label">Select all order numbers in this OTP</span>
                </button>
            </div>
            <div>
                <label for="return-handover-otp" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-slate-700">Handover OTP Code</label>
                <input id="return-handover-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9A-Za-z]{4,8}" maxlength="8" required autocomplete="one-time-code" placeholder="Enter 6-digit OTP" class="w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-center font-mono text-base font-bold tracking-widest text-slate-900 placeholder:font-sans placeholder:text-sm placeholder:font-normal placeholder:tracking-normal placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200">
            </div>
            <div id="return-otp-error" class="hidden rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-800" role="alert"></div>
            <div class="flex flex-col gap-2 pt-1 sm:flex-row sm:items-center sm:justify-between">
                <button type="button" id="resend-return-otp" class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 rounded-xl border border-indigo-200 bg-indigo-50 px-3.5 py-2.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100 disabled:cursor-wait disabled:opacity-60 transition">
                    <i class="fa-solid fa-rotate-right"></i>
                    <span>Resend OTP</span>
                </button>
                <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" id="cancel-return-otp" class="w-full sm:w-auto rounded-xl bg-slate-100 px-4 py-3 sm:py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-200">Cancel</button>
                    <button type="submit" id="submit-return-otp" class="w-full sm:w-auto rounded-xl bg-emerald-600 px-4 py-3 sm:py-2.5 text-sm font-semibold text-white hover:bg-emerald-500 disabled:cursor-wait disabled:opacity-60">Confirm Handover</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    window.RETURNS_CONFIG = {
        isAdmin: @json((bool) $isAdminAccount),
        currentStationId: @json($currentStationId),
        sendUrl: @json(route('api.operations.returns.send-contact')),
        pollUrl: @json($pollRouteUrl),
        updatePickupUrlTemplate: @json(route('api.operations.returns.update-pickup', ['pickupId' => '__PICKUP_ID__'])),
        createPickupUrlTemplate: @json(route('api.operations.returns.pickup', ['returnedPackageId' => '__RETURNED_PACKAGE_ID__'])),
        operationsBulkCreatePickupUrl: @json(route('api.operations.returns.pickup.bulk')),
        adminBulkCreatePickupUrl: @json($isAdminAccount ? route('admin.returns.pickup.bulk') : null),
        verifyOtpUrlTemplate: @json(route('api.operations.returns.verify-otp', ['pickupId' => '__PICKUP_ID__'])),
        resendOtpUrlTemplate: @json(route('api.operations.returns.resend-otp', ['pickupId' => '__PICKUP_ID__'])),
    };
</script>

<script>
(() => {
    const config = window.RETURNS_CONFIG || {};
    const isAdminAccount = Boolean(config.isAdmin);
    const operatorStationId = config.currentStationId ?? null;
    const allCheckboxes = () => [...document.querySelectorAll('.return-package-checkbox')];
    const selectableCheckboxes = () => allCheckboxes().filter((checkbox) => checkbox.dataset.lockedCompleted !== '1');
    const activeCheckboxes = () => allCheckboxes().filter((checkbox) => !checkbox.disabled && checkbox.dataset.lockedCompleted !== '1');
    const selectAll = document.getElementById('select-all-return-packages');
    const adminMassAssignToggle = document.getElementById('admin-mass-assign-toggle');
    const openButton = document.getElementById('verify-selected-returns');
    const selectedCount = document.getElementById('selected-return-count');
    const totalCountBadge = document.getElementById('total-return-packages-badge');
    const livePollDot = document.getElementById('live-poll-dot');
    const livePollText = document.getElementById('live-poll-text');
    const modal = document.getElementById('return-contact-modal');
    const form = document.getElementById('return-contact-form');
    const contactInput = document.getElementById('return-manager-contact');
    const sendButton = document.getElementById('send-return-contact');
    const errorBox = document.getElementById('return-contact-error');
    const alertBox = document.getElementById('return-send-alert');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const sendUrl = config.sendUrl;
    const pollUrl = config.pollUrl;

    const searchInput = document.getElementById('return-search-input');
    const filterButtons = [...document.querySelectorAll('.return-filter-btn')];
    let activeFilter = 'all';

    const pickupEditModal = document.getElementById('return-pickup-edit-modal');
    const pickupEditForm = document.getElementById('return-pickup-edit-form');
    const pickupEditId = document.getElementById('return-pickup-edit-id');
    const pickupEditError = document.getElementById('return-pickup-edit-error');
    const savePickupEditButton = document.getElementById('save-return-pickup-edit');
    const pickupEditTitle = document.getElementById('return-pickup-edit-title');
    const pickupSelectedBanner = document.getElementById('return-pickup-selected-banner');
    const pickupSelectedCount = document.getElementById('return-pickup-selected-count');
    const updatePickupUrlTemplate = config.updatePickupUrlTemplate;
    const createPickupUrlTemplate = config.createPickupUrlTemplate;
    const operationsBulkCreatePickupUrl = config.operationsBulkCreatePickupUrl;
    const adminBulkCreatePickupUrl = config.adminBulkCreatePickupUrl;

    const otpModal = document.getElementById('return-otp-modal');
    const otpForm = document.getElementById('return-otp-form');
    const otpPickupIdInput = document.getElementById('return-otp-pickup-id');
    const otpCodeInput = document.getElementById('return-handover-otp');
    const otpAgentSummary = document.getElementById('otp-agent-summary');
    const otpStationSummary = document.getElementById('otp-station-summary');
    const otpNoticeBox = document.getElementById('return-otp-notice');
    const otpExpiredBox = document.getElementById('return-otp-expired-box');
    const otpExpiredText = document.getElementById('return-otp-expired-text');
    const otpIncompleteWarning = document.getElementById('return-otp-incomplete-warning');
    const otpIncompleteText = document.getElementById('return-otp-incomplete-text');
    const selectAllOtpBatchBtn = document.getElementById('select-all-otp-batch-btn');
    const selectAllOtpBatchLabel = document.getElementById('select-all-otp-batch-label');
    const resendOtpButton = document.getElementById('resend-return-otp');
    const otpErrorBox = document.getElementById('return-otp-error');
    const submitOtpButton = document.getElementById('submit-return-otp');
    const verifyOtpUrlTemplate = config.verifyOtpUrlTemplate;
    const resendOtpUrlTemplate = config.resendOtpUrlTemplate;

    let activeReturnedPackageId = null;
    let activeTargetPackageIds = [];
    let activeOtpStationId = '';
    let activeOtpAgentPhone = '';
    let pendingOtpBatchAllIds = [];
    let isPolling = false;

    function logClientError(area, message, context = {}) {
        console.error(`[ReturnsUI:${area}] ${message}`, {
            isAdminAccount,
            operatorStationId,
            ...context,
        });
    }

    async function parseJsonSafe(response, contextLabel) {
        const rawText = await response.text();
        if (!rawText) return {};
        try {
            return JSON.parse(rawText);
        } catch (err) {
            logClientError(contextLabel, 'Non-JSON response', {
                status: response.status,
                preview: rawText.slice(0, 400),
            });
            if (response.status === 419) {
                throw new Error('Session expired (CSRF 419). Refresh the page and try again.');
            }
            if (response.status === 401) {
                throw new Error('Your session has expired. Please sign in again.');
            }
            throw new Error(`Server returned HTTP ${response.status} with an unexpected response.`);
        }
    }

    function setPollIndicator(state, label) {
        if (!livePollDot || !livePollText) return;
        livePollText.textContent = label;
        livePollDot.classList.remove('bg-emerald-500', 'bg-amber-500', 'bg-rose-500', 'animate-pulse');
        if (state === 'ok') {
            livePollDot.classList.add('bg-emerald-500', 'animate-pulse');
        } else if (state === 'paused') {
            livePollDot.classList.add('bg-amber-500');
        } else {
            livePollDot.classList.add('bg-rose-500');
        }
    }

    function isAdminCrossStationMode() {
        return Boolean(isAdminAccount && adminMassAssignToggle && adminMassAssignToggle.checked);
    }

    function showTopErrorAlert(message, context = {}) {
        logClientError('Alert', message, context);
        if (!alertBox) return;
        alertBox.className = 'rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs sm:text-sm font-medium text-rose-800';
        alertBox.textContent = message;
        alertBox.classList.remove('hidden');
    }

    function showTopSuccessAlert(message) {
        if (!alertBox) return;
        alertBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-medium text-emerald-800';
        alertBox.textContent = message;
        alertBox.classList.remove('hidden');
    }

    function showExpiredNotice(customMessage = '') {
        if (!otpExpiredBox) return;
        if (otpExpiredText && customMessage) {
            otpExpiredText.textContent = customMessage;
        }
        otpExpiredBox.classList.remove('hidden');
    }

    function hideExpiredNotice() {
        if (!otpExpiredBox) return;
        otpExpiredBox.classList.add('hidden');
    }

    function anyModalOpen() {
        return !modal.classList.contains('hidden')
            || !pickupEditModal.classList.contains('hidden')
            || !otpModal.classList.contains('hidden');
    }

    function getCheckboxStationId(checkbox) {
        if (checkbox.dataset.stationId !== undefined && checkbox.dataset.stationId !== '') {
            return String(checkbox.dataset.stationId).trim();
        }
        const item = checkbox.closest('[data-return-item]');
        return String(item?.dataset.stationId || '').trim();
    }

    function getCheckboxStationKey(checkbox) {
        if (checkbox.dataset.stationKey) {
            return checkbox.dataset.stationKey.trim().toLowerCase();
        }
        const item = checkbox.closest('[data-return-item]');
        return (item?.dataset.stationName || '').trim().toLowerCase();
    }

    function getCheckboxLinehaulKey(checkbox) {
        if (checkbox.dataset.linehaulKey !== undefined) {
            return checkbox.dataset.linehaulKey.trim().toUpperCase();
        }
        const item = checkbox.closest('[data-return-item]');
        return (item?.dataset.linehaulKey || item?.dataset.linehaulId || '').trim().toUpperCase();
    }

    function getLockedStationKey() {
        if (isAdminCrossStationMode()) return null;
        const checked = selectableCheckboxes().find((cb) => cb.checked);
        return checked ? getCheckboxStationKey(checked) : null;
    }

    function getLockedLinehaulKey() {
        if (!isAdminCrossStationMode()) return null;
        const checked = selectableCheckboxes().find((cb) => cb.checked);
        return checked ? getCheckboxLinehaulKey(checked) : null;
    }

    function validateOperatorStationOwnership(packageIds) {
        if (isAdminAccount) {
            return { valid: true, message: '', unauthorizedIds: [] };
        }

        if (!operatorStationId) {
            return {
                valid: false,
                message: 'Your account is not bound to a station. Contact an administrator.',
                unauthorizedIds: packageIds,
            };
        }

        const unauthorizedIds = packageIds.filter((pkgId) => {
            const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
            const rowStationId = String(row?.dataset.stationId || '').trim();
            return rowStationId !== String(operatorStationId);
        });

        if (unauthorizedIds.length > 0) {
            return {
                valid: false,
                message: 'You can only mass-assign pickup details to packages belonging to your own station.',
                unauthorizedIds,
            };
        }

        return { valid: true, message: '', unauthorizedIds: [] };
    }

    function validateLinehaulConsistency(packageIds) {
        const stationLinehaulMap = new Map();
        const distinctLinehauls = new Set();

        packageIds.forEach((pkgId) => {
            const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
            if (!row) return;
            const stName = row.dataset.stationName || 'Unassigned';
            const lhKey = (row.dataset.linehaulKey || row.dataset.linehaulId || '').trim().toUpperCase();
            distinctLinehauls.add(lhKey);
            if (!stationLinehaulMap.has(stName)) {
                stationLinehaulMap.set(stName, new Set());
            }
            stationLinehaulMap.get(stName).add(lhKey || 'No Linehaul');
        });

        if (stationLinehaulMap.size <= 1) {
            return { valid: true, message: '' };
        }

        if (distinctLinehauls.has('') || distinctLinehauls.size > 1) {
            const breakdown = [...stationLinehaulMap.entries()]
                .map(([st, lhs]) => `${st} (${[...lhs].join(', ')})`)
                .join('; ');
            return {
                valid: false,
                message: `Error: Cannot mass-assign or send OTP across stations that do not share the same linehaul (${breakdown}). Select stations sharing the same linehaul or process per station.`,
            };
        }

        return { valid: true, message: '' };
    }

    function findMissingOtpBatchSiblings(selectedIds, anchorPackageId = null) {
        const selectedSet = new Set(selectedIds.map((id) => String(id)));
        if (anchorPackageId) {
            selectedSet.add(String(anchorPackageId));
        }

        const batchKeys = new Set();
        selectedSet.forEach((pkgId) => {
            const row = document.querySelector(`[data-return-item="${CSS.escape(pkgId)}"]`);
            const batchKey = (row?.dataset.otpBatchKey || '').trim();
            if (batchKey) {
                batchKeys.add(batchKey);
            }
        });

        if (batchKeys.size === 0) {
            return {
                hasMissing: false,
                allBatchIds: [...selectedSet],
                missingIds: [],
                missingTrackingNumbers: [],
            };
        }

        const allBatchIds = new Set();
        const missingIds = [];
        const missingTrackingNumbers = [];

        document.querySelectorAll('[data-return-item]').forEach((item) => {
            const itemBatchKey = (item.dataset.otpBatchKey || '').trim();
            if (!itemBatchKey || !batchKeys.has(itemBatchKey)) return;

            const pkgId = String(item.dataset.returnItem);
            if (allBatchIds.has(pkgId)) return;
            allBatchIds.add(pkgId);

            if (!selectedSet.has(pkgId)) {
                missingIds.push(pkgId);
                const tracking = item.querySelector('.font-mono.font-bold')?.textContent?.trim() || `#${pkgId}`;
                missingTrackingNumbers.push(tracking);
            }
        });

        return {
            hasMissing: missingIds.length > 0,
            allBatchIds: [...allBatchIds],
            missingIds,
            missingTrackingNumbers,
        };
    }

    function hideIncompleteBatchWarning() {
        pendingOtpBatchAllIds = [];
        if (otpIncompleteWarning) {
            otpIncompleteWarning.classList.add('hidden');
        }
        if (otpIncompleteText) {
            otpIncompleteText.textContent = '';
        }
    }

    function showIncompleteBatchWarning(batchCheck) {
        if (!otpIncompleteWarning || !otpIncompleteText || !batchCheck.hasMissing) {
            hideIncompleteBatchWarning();
            return;
        }

        pendingOtpBatchAllIds = [...batchCheck.allBatchIds];
        const missingList = batchCheck.missingTrackingNumbers.join(', ');
        const totalCount = batchCheck.allBatchIds.length;

        otpIncompleteText.textContent =
            `Reminder: You have not selected all the order numbers currently awaiting this OTP (${missingList}). ` +
            `All ${totalCount} order numbers in this OTP batch must be selected so incomplete packages are not verified or sent.`;

        if (selectAllOtpBatchLabel) {
            selectAllOtpBatchLabel.textContent = `Select all ${totalCount} order numbers in this OTP`;
        }

        otpIncompleteWarning.classList.remove('hidden');
    }

    function openVerifyOtpModalWithContext({
        pickupId,
        returnedPackageId,
        stationId = '',
        stationName = '',
        agentName = '',
        agentPhone = '',
        otpExpired = false,
        noticeMessage = '',
        batchCheck = null,
    }) {
        activeReturnedPackageId = returnedPackageId ? String(returnedPackageId) : null;
        activeOtpStationId = stationId !== undefined && stationId !== null ? String(stationId) : '';
        activeOtpAgentPhone = String(agentPhone || '').trim().toLowerCase();

        otpPickupIdInput.value = pickupId ? String(pickupId) : '';
        const name = agentName || 'assigned agent';
        const phone = agentPhone ? ` (${agentPhone})` : '';
        otpAgentSummary.textContent = `${name}${phone}`;
        if (otpStationSummary) {
            otpStationSummary.textContent = stationName ? `· Station: ${stationName}` : '';
        }

        if (otpNoticeBox) {
            if (noticeMessage) {
                otpNoticeBox.textContent = noticeMessage;
                otpNoticeBox.classList.remove('hidden');
            } else {
                otpNoticeBox.textContent = '';
                otpNoticeBox.classList.add('hidden');
            }
        }

        if (otpExpired) {
            showExpiredNotice('This handover OTP has expired. Click Resend OTP below to get a fresh code and process the package(s).');
        } else {
            hideExpiredNotice();
        }

        if (batchCheck && batchCheck.hasMissing) {
            showIncompleteBatchWarning(batchCheck);
        } else {
            hideIncompleteBatchWarning();
        }

        otpCodeInput.value = '';
        otpErrorBox.classList.add('hidden');
        otpModal.classList.remove('hidden');
        otpModal.classList.add('flex');
        otpCodeInput.focus();
    }

    function findAlreadySentOtpContext(selectedIds) {
        for (const pkgId of selectedIds) {
            const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
            if (!row) continue;

            if (row.dataset.otpSent === '1' && row.dataset.pickupId) {
                return {
                    pickupId: row.dataset.pickupId,
                    returnedPackageId: String(pkgId),
                    stationId: row.dataset.stationId || '',
                    stationName: row.dataset.stationName || '',
                    agentName: row.dataset.agentNameAttr || row.querySelector('[data-agent-name]')?.textContent?.trim() || '',
                    agentPhone: row.dataset.agentPhoneAttr || row.querySelector('[data-agent-phone]')?.textContent?.trim() || '',
                    otpExpired: row.dataset.otpExpired === '1',
                };
            }

            const otpBtn = row.querySelector('[data-verify-return-otp]');
            if (otpBtn && otpBtn.dataset.pickupId) {
                return {
                    pickupId: otpBtn.dataset.pickupId,
                    returnedPackageId: otpBtn.dataset.returnedPackageId || String(pkgId),
                    stationId: otpBtn.dataset.stationIdValue ?? row.dataset.stationId ?? '',
                    stationName: otpBtn.dataset.stationNameValue || row.dataset.stationName || '',
                    agentName: otpBtn.dataset.agentNameValue || '',
                    agentPhone: otpBtn.dataset.agentPhoneValue || '',
                    otpExpired: otpBtn.dataset.otpExpiredValue === '1' || row.dataset.otpExpired === '1',
                };
            }
        }

        return null;
    }

    function enforceStationLock() {
        const crossStation = isAdminCrossStationMode();
        const lockedStation = getLockedStationKey();
        const lockedLinehaul = getLockedLinehaulKey();
        const firstChecked = selectableCheckboxes().find((cb) => cb.checked);
        const lockedStationForLinehaul = firstChecked ? getCheckboxStationKey(firstChecked) : '';

        selectableCheckboxes().forEach((checkbox) => {
            const cbStationId = getCheckboxStationId(checkbox);
            const cbStation = getCheckboxStationKey(checkbox);
            const cbLinehaul = getCheckboxLinehaulKey(checkbox);

            let shouldDisable = false;
            if (!isAdminAccount && operatorStationId && cbStationId && cbStationId !== String(operatorStationId)) {
                shouldDisable = true;
            } else if (!crossStation) {
                shouldDisable = lockedStation !== null && cbStation !== lockedStation;
            } else if (lockedLinehaul !== null) {
                shouldDisable = lockedLinehaul === ''
                    ? cbStation !== lockedStationForLinehaul
                    : cbLinehaul !== lockedLinehaul;
            }

            if (shouldDisable) {
                checkbox.checked = false;
                checkbox.disabled = true;
                checkbox.classList.add('opacity-40', 'cursor-not-allowed');
            } else {
                checkbox.disabled = false;
                checkbox.classList.remove('opacity-40', 'cursor-not-allowed');
            }
        });

        document.querySelectorAll('[data-verify-return-otp]').forEach((btn) => {
            const item = btn.closest('[data-return-item]');
            const btnStationId = String(btn.dataset.stationIdValue ?? item?.dataset.stationId ?? '').trim();
            const btnStation = (btn.dataset.stationKey || item?.dataset.stationName || '').trim().toLowerCase();
            const isForeignStation = !isAdminAccount && operatorStationId && btnStationId && btnStationId !== String(operatorStationId);
            const isDifferentStation = !crossStation && lockedStation !== null && btnStation !== lockedStation;
            const shouldDisable = Boolean(isForeignStation || isDifferentStation);

            btn.disabled = shouldDisable;
            btn.classList.toggle('opacity-40', shouldDisable);
            btn.classList.toggle('cursor-not-allowed', shouldDisable);
        });

        document.querySelectorAll('[data-create-return-pickup]').forEach((btn) => {
            const item = btn.closest('[data-return-item]');
            const btnStationId = String(item?.dataset.stationId || '').trim();
            const btnStation = (btn.dataset.stationKey || item?.dataset.stationName || '').trim().toLowerCase();
            const btnLinehaul = (btn.dataset.linehaulKey || item?.dataset.linehaulKey || '').trim().toUpperCase();
            const isForeignStation = !isAdminAccount && operatorStationId && btnStationId && btnStationId !== String(operatorStationId);
            const isDifferent = !crossStation
                ? (lockedStation !== null && btnStation !== lockedStation)
                : (lockedLinehaul !== null && lockedLinehaul !== '' && btnLinehaul !== lockedLinehaul);
            const shouldDisable = Boolean(isForeignStation || isDifferent);

            btn.disabled = shouldDisable;
            btn.classList.toggle('opacity-40', shouldDisable);
            btn.classList.toggle('cursor-not-allowed', shouldDisable);
        });
    }

    function selectedPackageIds() {
        const ids = new Set(
            activeCheckboxes()
                .filter((checkbox) => checkbox.checked)
                .map((checkbox) => checkbox.value)
        );
        return [...ids];
    }

    function syncPackageCheckboxes(packageId, checked) {
        selectableCheckboxes().forEach((checkbox) => {
            if (checkbox.value === String(packageId)) {
                checkbox.checked = checked;
            }
        });
    }

    function updateSelection() {
        enforceStationLock();

        const eligibleForSelectAll = selectableCheckboxes().filter((cb) => !cb.disabled);
        const uniqueEligibleIds = new Set(eligibleForSelectAll.map((checkbox) => checkbox.value));
        const selectedIds = selectedPackageIds();
        const count = selectedIds.length;

        selectedCount.textContent = String(count);
        openButton.disabled = count === 0;

        if (selectAll) {
            selectAll.checked = uniqueEligibleIds.size > 0 && count === uniqueEligibleIds.size;
            selectAll.indeterminate = count > 0 && count < uniqueEligibleIds.size;
            selectAll.disabled = uniqueEligibleIds.size === 0;
        }
    }

    function applyFilters() {
        const query = (searchInput?.value || '').trim().toLowerCase();
        const mobileItems = [...document.querySelectorAll('.md\\:hidden [data-return-item]')];
        const desktopItems = [...document.querySelectorAll('.hidden.md\\:block [data-return-item]')];

        const matchesItem = (item) => {
            const isVerified = item.dataset.otpVerified === '1';
            const matchesFilter =
                activeFilter === 'all' ||
                (activeFilter === 'verified' && isVerified) ||
                (activeFilter === 'awaiting-otp' && !isVerified) ||
                item.dataset.sendState === activeFilter;
            const matchesSearch = !query || (item.dataset.searchText || '').includes(query);
            return matchesFilter && matchesSearch;
        };

        let visibleMobile = 0;
        mobileItems.forEach((item) => {
            const show = matchesItem(item);
            item.classList.toggle('hidden', !show);
            if (show) visibleMobile++;
        });

        let visibleDesktop = 0;
        desktopItems.forEach((item) => {
            const show = matchesItem(item);
            item.classList.toggle('hidden', !show);
            if (show) visibleDesktop++;
        });

        const mobileInitial = document.getElementById('mobile-empty-initial-state');
        if (mobileInitial) {
            mobileInitial.classList.toggle('hidden', mobileItems.length > 0);
        }

        const desktopInitial = document.getElementById('desktop-empty-initial-state');
        if (desktopInitial) {
            desktopInitial.classList.toggle('hidden', desktopItems.length > 0);
        }

        const mobileEmpty = document.getElementById('mobile-empty-filter-state');
        if (mobileEmpty && mobileItems.length > 0) {
            mobileEmpty.classList.toggle('hidden', visibleMobile > 0);
        }

        const desktopEmpty = document.getElementById('desktop-empty-filter-state');
        if (desktopEmpty && desktopItems.length > 0) {
            desktopEmpty.classList.toggle('hidden', visibleDesktop > 0);
        }
    }

    function refreshSearchBlobForPackage(packageId) {
        document.querySelectorAll(`[data-return-item="${CSS.escape(String(packageId))}"]`).forEach((item) => {
            const textParts = [
                item.querySelector('.font-mono.font-bold')?.textContent || '',
                item.dataset.linehaulId || '',
                item.dataset.stationName || '',
                item.querySelector('[data-return-reason]')?.textContent || '',
                item.querySelector('[data-package-status-badge]')?.textContent || '',
                item.querySelector('[data-agent-name]')?.textContent || '',
                item.querySelector('[data-agent-phone]')?.textContent || '',
                item.querySelector('[data-report-recipient-cell]')?.textContent || '',
            ];
            item.dataset.searchText = textParts.join(' ').toLowerCase();
        });
    }

    function closeModal() {
        modal.classList.remove('flex');
        modal.classList.add('hidden');
    }

    function closePickupEditModal() {
        pickupEditModal.classList.remove('flex');
        pickupEditModal.classList.add('hidden');
    }

    function closeOtpModal() {
        otpModal.classList.remove('flex');
        otpModal.classList.add('hidden');
        if (otpNoticeBox) {
            otpNoticeBox.textContent = '';
            otpNoticeBox.classList.add('hidden');
        }
        hideExpiredNotice();
        hideIncompleteBatchWarning();
        otpForm.reset();
    }

    function openCreatePickupModalForPackages(packageIds, prefill = {}) {
        const normalizedIds = [...new Set(packageIds.map((id) => String(id)).filter(Boolean))];
        if (normalizedIds.length === 0) return;

        const ownershipCheck = validateOperatorStationOwnership(normalizedIds);
        if (!ownershipCheck.valid) {
            showTopErrorAlert(ownershipCheck.message, {
                unauthorizedIds: ownershipCheck.unauthorizedIds,
            });
            return;
        }

        const linehaulCheck = validateLinehaulConsistency(normalizedIds);
        if (!linehaulCheck.valid) {
            showTopErrorAlert(linehaulCheck.message, { packageIds: normalizedIds });
            return;
        }

        const existingOtp = findAlreadySentOtpContext(normalizedIds);
        if (existingOtp && existingOtp.pickupId) {
            const batchCheck = findMissingOtpBatchSiblings(normalizedIds, existingOtp.returnedPackageId);
            openVerifyOtpModalWithContext({
                ...existingOtp,
                noticeMessage: existingOtp.otpExpired
                    ? ''
                    : 'OTP already sent for this package. Enter the handover OTP to complete verification.',
                batchCheck,
            });
            return;
        }

        activeReturnedPackageId = normalizedIds[0];
        activeTargetPackageIds = normalizedIds;

        pickupEditForm.dataset.mode = normalizedIds.length > 1 ? 'bulk-create' : 'create';
        pickupEditId.value = '';
        pickupEditTitle.textContent = normalizedIds.length > 1
            ? `Assign pickup details (${normalizedIds.length} packages)`
            : 'Assign pickup details';
        savePickupEditButton.textContent = 'Assign agent and send OTP';

        if (pickupSelectedBanner && pickupSelectedCount) {
            if (normalizedIds.length > 1) {
                pickupSelectedCount.textContent = String(normalizedIds.length);
                pickupSelectedBanner.classList.remove('hidden');
            } else {
                pickupSelectedBanner.classList.add('hidden');
            }
        }

        document.getElementById('return-pickup-agent-name').value = prefill.agentName || '';
        document.getElementById('return-pickup-agent-phone').value = prefill.agentPhone || '';
        document.getElementById('return-pickup-agent-id').value = prefill.agentIdDetails || '';

        pickupEditError.classList.add('hidden');
        pickupEditModal.classList.remove('hidden');
        pickupEditModal.classList.add('flex');
        document.getElementById('return-pickup-agent-name').focus();
    }

    function renderPickupContainer(container, pickupPayload, pickupId, returnedPackageId) {
        const isMobileCard = !container.matches('td');
        const parentItem = container.closest('[data-return-item]');
        const stationIdVal = parentItem?.dataset.stationId || '';
        const stationNameVal = parentItem?.dataset.stationName || '';
        const stationKeyVal = stationNameVal.trim().toLowerCase();
        const linehaulKeyVal = (parentItem?.dataset.linehaulKey || parentItem?.dataset.linehaulId || '').trim().toUpperCase();
        const isExpired = Boolean(pickupPayload && !pickupPayload.otp_verified && pickupPayload.otp_expired);

        if (parentItem) {
            parentItem.dataset.pickupId = pickupId ? String(pickupId) : '';
            parentItem.dataset.agentNameAttr = String(pickupPayload?.agent_name || '');
            parentItem.dataset.agentPhoneAttr = String(pickupPayload?.agent_phone || '').trim().toLowerCase();
            parentItem.dataset.otpVerified = pickupPayload?.otp_verified ? '1' : '0';
            parentItem.dataset.otpSent = pickupPayload && !pickupPayload.otp_verified ? '1' : '0';
            parentItem.dataset.otpExpired = isExpired ? '1' : '0';
            if (!pickupPayload || pickupPayload.otp_verified) {
                parentItem.dataset.otpBatchKey = '';
            }
        }

        container.replaceChildren();

        if (isMobileCard) {
            const label = document.createElement('div');
            label.className = 'text-[10px] font-semibold uppercase tracking-wider text-slate-400';
            label.textContent = 'Agent Pickup Details';
            container.appendChild(label);
        }

        if (!pickupPayload) {
            const pendingSpan = document.createElement('span');
            pendingSpan.className = isMobileCard ? 'text-slate-400 italic block' : 'text-slate-400 italic';
            pendingSpan.textContent = 'Pending Handover Assignment';

            const assignBtn = document.createElement('button');
            assignBtn.type = 'button';
            assignBtn.className = isMobileCard
                ? 'mt-1.5 inline-block rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-40 disabled:cursor-not-allowed'
                : 'mt-2 block rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100 disabled:opacity-40 disabled:cursor-not-allowed';
            assignBtn.dataset.createReturnPickup = '';
            assignBtn.dataset.stationKey = stationKeyVal;
            assignBtn.dataset.linehaulKey = linehaulKeyVal;
            assignBtn.dataset.returnedPackageId = String(returnedPackageId);
            assignBtn.textContent = 'Assign pickup details';

            container.append(pendingSpan, assignBtn);
            return;
        }

        const agentName = document.createElement('div');
        agentName.className = 'font-medium text-slate-800';
        agentName.dataset.agentName = '';
        agentName.textContent = pickupPayload.agent_name;

        const agentPhone = document.createElement('div');
        agentPhone.className = isMobileCard
            ? 'text-[11px] text-slate-500 font-mono'
            : 'text-[11px] text-slate-400 font-mono';
        agentPhone.dataset.agentPhone = '';
        agentPhone.textContent = pickupPayload.agent_phone;

        if (pickupPayload.otp_verified) {
            const lockedBadge = document.createElement('span');
            lockedBadge.className = 'mt-1 inline-block text-[10px] font-semibold uppercase text-emerald-700';
            lockedBadge.dataset.otpLockedBadge = '';
            lockedBadge.textContent = 'Handover verified · locked';
            container.append(agentName, agentPhone, lockedBadge);
            return;
        }

        if (isExpired) {
            const expiredBadge = document.createElement('span');
            expiredBadge.className = 'mt-1 inline-block rounded-full bg-amber-100 border border-amber-300 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-900';
            expiredBadge.dataset.otpExpiredBadge = '';
            expiredBadge.textContent = 'OTP Expired';
            container.append(agentName, agentPhone, expiredBadge);
        } else {
            container.append(agentName, agentPhone);
        }

        const actionsWrap = document.createElement('div');
        actionsWrap.className = isMobileCard
            ? 'mt-2 flex flex-wrap items-center gap-2'
            : 'mt-2 flex flex-wrap items-center gap-1.5';
        actionsWrap.dataset.pickupActions = '';

        const verifyBtn = document.createElement('button');
        verifyBtn.type = 'button';
        verifyBtn.className = isMobileCard
            ? 'rounded-lg bg-emerald-600 px-3 py-1.5 text-[11px] font-semibold text-white hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed'
            : 'rounded-lg bg-emerald-600 px-2.5 py-1.5 text-[10px] font-semibold text-white hover:bg-emerald-500 disabled:opacity-40 disabled:cursor-not-allowed';
        verifyBtn.dataset.verifyReturnOtp = '';
        verifyBtn.dataset.stationKey = stationKeyVal;
        verifyBtn.dataset.linehaulKey = linehaulKeyVal;
        verifyBtn.dataset.pickupId = String(pickupId);
        verifyBtn.dataset.returnedPackageId = String(returnedPackageId);
        verifyBtn.dataset.stationIdValue = stationIdVal;
        verifyBtn.dataset.stationNameValue = stationNameVal;
        verifyBtn.dataset.agentNameValue = pickupPayload.agent_name;
        verifyBtn.dataset.agentPhoneValue = pickupPayload.agent_phone;
        verifyBtn.dataset.otpExpiredValue = isExpired ? '1' : '0';
        verifyBtn.textContent = 'Verify OTP';

        const editButton = document.createElement('button');
        editButton.type = 'button';
        editButton.className = isMobileCard
            ? 'rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-[11px] font-semibold text-indigo-700 hover:bg-indigo-100'
            : 'rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1.5 text-[10px] font-semibold text-indigo-700 hover:bg-indigo-100';
        editButton.dataset.editReturnPickup = '';
        editButton.dataset.pickupId = String(pickupId);
        editButton.dataset.returnedPackageId = String(returnedPackageId);
        editButton.dataset.agentNameValue = pickupPayload.agent_name;
        editButton.dataset.agentPhoneValue = pickupPayload.agent_phone;
        editButton.dataset.agentIdDetailsValue = pickupPayload.agent_id_details || '';
        editButton.textContent = 'Edit pickup details';

        actionsWrap.append(verifyBtn, editButton);
        container.append(actionsWrap);
    }

    function markPickupVerified(container) {
        const parentItem = container.closest('[data-return-item]');
        if (parentItem) {
            parentItem.dataset.otpVerified = '1';
            parentItem.dataset.otpSent = '0';
            parentItem.dataset.otpExpired = '0';
            parentItem.dataset.otpBatchKey = '';
        }
        container.querySelector('[data-otp-expired-badge]')?.remove();
        container.querySelector('[data-pickup-actions]')?.remove();
        if (!container.querySelector('[data-otp-locked-badge]')) {
            const lockedBadge = document.createElement('span');
            lockedBadge.className = 'mt-1 inline-block text-[10px] font-semibold uppercase text-emerald-700';
            lockedBadge.dataset.otpLockedBadge = '';
            lockedBadge.textContent = 'Handover verified · locked';
            container.appendChild(lockedBadge);
        }
    }

    function renderSentRecipient(cell, result) {
        const isMobileCard = !cell.matches('td');
        cell.replaceChildren();

        if (!result || !result.recipient) {
            if (isMobileCard) {
                const label = document.createElement('span');
                label.className = 'text-[10px] font-semibold uppercase tracking-wider text-slate-400 shrink-0';
                label.textContent = 'Report Sent To';

                const wrapper = document.createElement('div');
                wrapper.className = 'text-right';
                const notSent = document.createElement('span');
                notSent.className = 'text-slate-400 italic';
                notSent.textContent = 'Not sent';
                wrapper.appendChild(notSent);
                cell.append(label, wrapper);
            } else {
                const notSent = document.createElement('span');
                notSent.className = 'text-slate-400 italic';
                notSent.textContent = 'Not sent';
                cell.appendChild(notSent);
            }
            return;
        }

        const channelLabel = result.channel ? `${result.channel[0].toUpperCase()}${result.channel.slice(1)}` : 'Report';
        const timeLabel = result.sent_at_label || '';

        const recipient = document.createElement('div');
        recipient.className = 'font-medium text-slate-800';
        recipient.textContent = result.recipient;

        const metadata = document.createElement('div');
        metadata.className = 'text-[11px] text-slate-500';
        metadata.textContent = timeLabel ? `${channelLabel} · ${timeLabel}` : channelLabel;

        if (isMobileCard) {
            const label = document.createElement('span');
            label.className = 'text-[10px] font-semibold uppercase tracking-wider text-slate-400 shrink-0';
            label.textContent = 'Report Sent To';

            const wrapper = document.createElement('div');
            wrapper.className = 'text-right';
            wrapper.append(recipient, metadata);
            cell.append(label, wrapper);
        } else {
            cell.append(recipient, metadata);
        }
    }

    function syncItemFromPollRecord(item, record) {
        const recordId = record.id ?? record.returned_package_id;
        const stationName = record.station_name || item.dataset.stationName || 'Unassigned';
        const stationKey = (record.station_key || stationName).trim().toLowerCase();
        const linehaulId = String(record.linehaul_id ?? item.dataset.linehaulId ?? '').trim();
        const linehaulKey = (record.linehaul_key || linehaulId).trim().toUpperCase();
        const isVerified = Boolean(record.otp_verified ?? record.pickup?.otp_verified);
        const nextExpired = Boolean(record.pickup && !isVerified && record.pickup.otp_expired);

        item.dataset.stationId = record.station_id ? String(record.station_id) : (item.dataset.stationId || '');
        item.dataset.stationName = stationName;
        item.dataset.stationKey = stationKey;
        item.dataset.linehaulId = linehaulId;
        item.dataset.linehaulKey = linehaulKey;
        item.dataset.sendState = record.report_sent_at ? 'sent' : 'pending';
        item.dataset.otpVerified = isVerified ? '1' : '0';
        item.dataset.otpSent = record.otp_already_sent ? '1' : '0';
        item.dataset.otpExpired = nextExpired ? '1' : '0';
        item.dataset.otpBatchKey = record.otp_batch_key || '';
        item.dataset.pickupId = record.pickup?.id ? String(record.pickup.id) : '';
        item.dataset.agentNameAttr = String(record.pickup?.agent_name || '');
        item.dataset.agentPhoneAttr = String(record.pickup?.agent_phone || '').trim().toLowerCase();

        const statusBadge = item.querySelector('[data-package-status-badge]');
        if (statusBadge && record.status && statusBadge.textContent.trim() !== String(record.status).trim()) {
            statusBadge.textContent = record.status;
        }

        const reasonEl = item.querySelector('[data-return-reason]');
        if (reasonEl && record.reason !== undefined && reasonEl.textContent.trim() !== String(record.reason || '—').trim()) {
            reasonEl.textContent = record.reason || '—';
        }

        const dateEl = item.querySelector('[data-return-date]');
        if (dateEl && record.return_date_label && dateEl.textContent.trim() !== String(record.return_date_label).trim()) {
            dateEl.textContent = record.return_date_label;
        }

        const pickupContainer = item.querySelector('[data-pickup-container]');
        if (pickupContainer) {
            const currentAgent = pickupContainer.querySelector('[data-agent-name]')?.textContent.trim() || '';
            const currentPhone = pickupContainer.querySelector('[data-agent-phone]')?.textContent.trim() || '';
            const currentVerified = Boolean(pickupContainer.querySelector('[data-otp-locked-badge]'));
            const currentExpiredBadge = Boolean(pickupContainer.querySelector('[data-otp-expired-badge]'));
            const nextAgent = record.pickup?.agent_name || '';
            const nextPhone = record.pickup?.agent_phone || '';

            if (
                currentAgent !== nextAgent
                || currentPhone !== nextPhone
                || currentVerified !== isVerified
                || currentExpiredBadge !== nextExpired
            ) {
                renderPickupContainer(pickupContainer, record.pickup, record.pickup?.id || '', recordId);
            }
        }

        const checkbox = item.querySelector('.return-package-checkbox');
        if (checkbox) {
            checkbox.dataset.stationId = item.dataset.stationId;
            checkbox.dataset.stationKey = stationKey;
            checkbox.dataset.linehaulKey = linehaulKey;
            if (!checkbox.checked) {
                const isCompleted = Boolean(record.report_sent_at) || isVerified || record.status === 'Returned to Jumia Network';
                checkbox.dataset.lockedCompleted = isCompleted ? '1' : '0';
                if (isCompleted) {
                    checkbox.checked = Boolean(record.report_sent_at);
                    checkbox.disabled = true;
                    checkbox.classList.toggle('opacity-50', isVerified && !record.report_sent_at);
                    checkbox.classList.toggle('cursor-not-allowed', isVerified && !record.report_sent_at);
                    const selectionCell = checkbox.closest('[data-selection-cell]');
                    if (record.report_sent_at && selectionCell && !selectionCell.querySelector('[data-sent-badge]')) {
                        const sentLabel = document.createElement('span');
                        sentLabel.dataset.sentBadge = '';
                        sentLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                        sentLabel.textContent = 'Sent';
                        selectionCell.appendChild(sentLabel);
                    } else if (isVerified && !record.report_sent_at && selectionCell && !selectionCell.querySelector('[data-verified-badge]')) {
                        const verifiedLabel = document.createElement('span');
                        verifiedLabel.dataset.verifiedBadge = '';
                        verifiedLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                        verifiedLabel.textContent = 'Verified';
                        selectionCell.appendChild(verifiedLabel);
                    }
                }
            }
        }

        const recipientCell = item.querySelector('[data-report-recipient-cell]');
        if (recipientCell && record.report_sent_at && record.report_recipient) {
            renderSentRecipient(recipientCell, {
                recipient: record.report_recipient,
                channel: record.report_channel || 'email',
                sent_at_label: record.report_sent_at_label || '',
            });
        }

        if (recordId) {
            refreshSearchBlobForPackage(recordId);
        }
    }

    async function pollReturnsLive() {
        if (isPolling || !pollUrl) return;
        if (document.hidden) {
            setPollIndicator('paused', 'Paused (tab hidden)');
            return;
        }
        if (anyModalOpen()) {
            setPollIndicator('paused', 'Paused (modal open)');
            return;
        }

        isPolling = true;
        try {
            const separator = pollUrl.includes('?') ? '&' : '?';
            const response = await fetch(`${pollUrl}${separator}_=${Date.now()}`, {
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) {
                logClientError('poll', 'Request failed', { pollUrl, status: response.status });
                setPollIndicator('error', `Retry · HTTP ${response.status}`);
                return;
            }

            const data = await parseJsonSafe(response, 'returns-poll');
            const rawReturns = data?.returns ?? data?.data ?? [];
            const records = Array.isArray(rawReturns)
                ? rawReturns
                : (rawReturns && typeof rawReturns === 'object' ? Object.values(rawReturns) : []);

            const existingRowCount = document.querySelectorAll('.hidden.md\\:block [data-return-item]').length;
            if (records.length > 0 && existingRowCount === 0) {
                window.location.reload();
                return;
            }

            const computedTotal = typeof data?.total_count === 'number'
                ? data.total_count
                : records.length;

            if (totalCountBadge) {
                totalCountBadge.textContent = `${computedTotal} Total Packages`;
            }

            records.forEach((record) => {
                const recId = record?.id ?? record?.returned_package_id;
                if (!recId) return;
                document.querySelectorAll(`[data-return-item="${CSS.escape(String(recId))}"]`).forEach((item) => {
                    syncItemFromPollRecord(item, record);
                });
            });

            updateSelection();
            applyFilters();
            setPollIndicator('ok', 'Live · 3s');
        } catch (error) {
            logClientError('poll', 'Network error', { error: error?.message || error });
            setPollIndicator('error', 'Reconnecting · 3s');
        } finally {
            isPolling = false;
        }
    }

    selectAllOtpBatchBtn?.addEventListener('click', () => {
        if (pendingOtpBatchAllIds.length === 0) return;
        pendingOtpBatchAllIds.forEach((pkgId) => {
            syncPackageCheckboxes(pkgId, true);
        });
        updateSelection();
        hideIncompleteBatchWarning();
        otpErrorBox.classList.add('hidden');
        otpCodeInput.focus();
    });

    resendOtpButton?.addEventListener('click', async () => {
        const pickupId = otpPickupIdInput.value;
        if (!pickupId) return;

        const resendLabel = resendOtpButton.querySelector('span');
        const originalText = resendLabel ? resendLabel.textContent : 'Resend OTP';
        resendOtpButton.disabled = true;
        if (resendLabel) resendLabel.textContent = 'Resending...';
        otpErrorBox.classList.add('hidden');

        try {
            const endpoint = resendOtpUrlTemplate.replace('__PICKUP_ID__', encodeURIComponent(pickupId));
            const currentChecked = selectedPackageIds();
            const matchingCheckedIds = [...new Set([
                ...currentChecked.filter((pkgId) => {
                    const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
                    if (!row) return false;
                    const rowAgentPhone = (row.dataset.agentPhoneAttr || '').trim().toLowerCase();
                    return !activeOtpAgentPhone || rowAgentPhone === activeOtpAgentPhone;
                }),
                ...(activeReturnedPackageId ? [String(activeReturnedPackageId)] : []),
            ])].map((id) => Number(id));

            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({
                    package_ids: matchingCheckedIds,
                }),
            });
            const result = await parseJsonSafe(response, 'returns-otp-resend');

            if (!response.ok) {
                logClientError('otp-resend', 'Request failed', { endpoint, status: response.status, result });
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'Unable to resend OTP.');
            }

            const refreshedIds = Array.isArray(result.package_ids) && result.package_ids.length > 0
                ? result.package_ids.map((id) => String(id))
                : (activeReturnedPackageId ? [String(activeReturnedPackageId)] : []);

            refreshedIds.forEach((pkgId) => {
                document.querySelectorAll(`[data-return-item="${CSS.escape(pkgId)}"]`).forEach((item) => {
                    item.dataset.otpSent = '1';
                    item.dataset.otpExpired = '0';
                    item.querySelector('[data-otp-expired-badge]')?.remove();
                    item.querySelectorAll('[data-verify-return-otp]').forEach((btn) => {
                        btn.dataset.otpExpiredValue = '0';
                    });
                });
            });

            hideExpiredNotice();
            if (otpNoticeBox) {
                otpNoticeBox.textContent = result.message || 'A fresh OTP has been sent. Enter the new code below.';
                otpNoticeBox.classList.remove('hidden');
            }
            otpCodeInput.value = '';
            otpCodeInput.focus();
            showTopSuccessAlert(result.message || 'A fresh OTP has been sent.');
        } catch (error) {
            logClientError('otp-resend', 'Error', { error: error?.message || error });
            otpErrorBox.textContent = error.message || 'A network error prevented resending the OTP.';
            otpErrorBox.classList.remove('hidden');
        } finally {
            resendOtpButton.disabled = false;
            if (resendLabel) resendLabel.textContent = originalText;
        }
    });

    adminMassAssignToggle?.addEventListener('change', () => {
        updateSelection();
    });

    searchInput?.addEventListener('input', applyFilters);

    filterButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.returnFilter || 'all';
            filterButtons.forEach((b) => {
                const isSelected = b === btn;
                b.className = isSelected
                    ? 'return-filter-btn rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white transition'
                    : 'return-filter-btn rounded-lg bg-white border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 transition';
            });
            applyFilters();
        });
    });

    selectAll?.addEventListener('change', () => {
        const candidates = selectableCheckboxes().filter((cb) => !cb.disabled);
        if (candidates.length === 0) return;

        if (!selectAll.checked) {
            candidates.forEach((checkbox) => {
                checkbox.checked = false;
            });
            updateSelection();
            return;
        }

        if (isAdminCrossStationMode()) {
            const firstChecked = candidates.find((cb) => cb.checked) ?? candidates[0];
            const targetLinehaul = getCheckboxLinehaulKey(firstChecked);
            const targetStation = getCheckboxStationKey(firstChecked);

            candidates.forEach((checkbox) => {
                if (targetLinehaul !== '') {
                    checkbox.checked = getCheckboxLinehaulKey(checkbox) === targetLinehaul;
                } else {
                    checkbox.checked = getCheckboxStationKey(checkbox) === targetStation;
                }
            });
            updateSelection();
            return;
        }

        const targetStation = getLockedStationKey() ?? getCheckboxStationKey(candidates[0]);
        candidates.forEach((checkbox) => {
            checkbox.checked = getCheckboxStationKey(checkbox) === targetStation;
        });
        updateSelection();
    });

    document.addEventListener('change', (event) => {
        const checkbox = event.target.closest('.return-package-checkbox');
        if (!checkbox || checkbox.disabled || checkbox.dataset.lockedCompleted === '1') return;

        const cbStationId = getCheckboxStationId(checkbox);
        if (!isAdminAccount && operatorStationId && cbStationId && cbStationId !== String(operatorStationId)) {
            checkbox.checked = false;
            showTopErrorAlert('You can only select packages belonging to your assigned station.', {
                packageId: checkbox.value,
                packageStationId: cbStationId,
            });
            updateSelection();
            return;
        }

        const crossStation = isAdminCrossStationMode();
        const lockedStation = getLockedStationKey();
        const lockedLinehaul = getLockedLinehaulKey();
        const cbStation = getCheckboxStationKey(checkbox);

        if (checkbox.checked) {
            if (!crossStation && lockedStation !== null && cbStation !== lockedStation) {
                checkbox.checked = false;
                showTopErrorAlert('Cannot select packages from different stations unless Admin multi-station mass assign is enabled for the same linehaul.');
                updateSelection();
                return;
            }

            if (crossStation && lockedLinehaul !== null) {
                const candidateIds = [...new Set([...selectedPackageIds(), checkbox.value])];
                const linehaulCheck = validateLinehaulConsistency(candidateIds);
                if (!linehaulCheck.valid) {
                    checkbox.checked = false;
                    showTopErrorAlert(linehaulCheck.message);
                    updateSelection();
                    return;
                }
            }
        }

        syncPackageCheckboxes(checkbox.value, checkbox.checked);
        updateSelection();
    });

    openButton?.addEventListener('click', () => {
        const selectedIds = selectedPackageIds();
        if (selectedIds.length === 0) return;

        const ownershipCheck = validateOperatorStationOwnership(selectedIds);
        if (!ownershipCheck.valid) {
            showTopErrorAlert(ownershipCheck.message, { unauthorizedIds: ownershipCheck.unauthorizedIds });
            return;
        }

        const linehaulCheck = validateLinehaulConsistency(selectedIds);
        if (!linehaulCheck.valid) {
            showTopErrorAlert(linehaulCheck.message, { packageIds: selectedIds });
            return;
        }

        const existingOtp = findAlreadySentOtpContext(selectedIds);
        if (existingOtp && existingOtp.pickupId) {
            const batchCheck = findMissingOtpBatchSiblings(selectedIds, existingOtp.returnedPackageId);
            openVerifyOtpModalWithContext({
                ...existingOtp,
                noticeMessage: existingOtp.otpExpired
                    ? ''
                    : 'OTP already sent for this package. Enter the handover OTP to complete verification.',
                batchCheck,
            });
            return;
        }

        openCreatePickupModalForPackages(selectedIds);
    });

    document.getElementById('close-return-contact')?.addEventListener('click', closeModal);
    document.getElementById('cancel-return-contact')?.addEventListener('click', closeModal);
    document.getElementById('close-return-pickup-edit')?.addEventListener('click', closePickupEditModal);
    document.getElementById('cancel-return-pickup-edit')?.addEventListener('click', closePickupEditModal);
    document.getElementById('close-return-otp')?.addEventListener('click', closeOtpModal);
    document.getElementById('cancel-return-otp')?.addEventListener('click', closeOtpModal);

    document.addEventListener('click', (event) => {
        const otpButton = event.target.closest('[data-verify-return-otp]');
        if (otpButton) {
            if (otpButton.disabled) return;
            const container = otpButton.closest('[data-return-item]');
            const returnedPkgId = otpButton.dataset.returnedPackageId || container?.dataset.returnItem || null;
            const currentChecked = selectedPackageIds();
            const candidateIds = currentChecked.length > 0
                ? [...new Set([...currentChecked, ...(returnedPkgId ? [String(returnedPkgId)] : [])])]
                : (returnedPkgId ? [String(returnedPkgId)] : []);

            const ownershipCheck = validateOperatorStationOwnership(candidateIds);
            if (!ownershipCheck.valid) {
                showTopErrorAlert(ownershipCheck.message, { unauthorizedIds: ownershipCheck.unauthorizedIds });
                return;
            }

            const linehaulCheck = validateLinehaulConsistency(candidateIds);
            if (!linehaulCheck.valid) {
                showTopErrorAlert(linehaulCheck.message, { packageIds: candidateIds });
                return;
            }

            const batchCheck = findMissingOtpBatchSiblings(currentChecked, returnedPkgId);

            openVerifyOtpModalWithContext({
                pickupId: otpButton.dataset.pickupId || '',
                returnedPackageId: returnedPkgId,
                stationId: otpButton.dataset.stationIdValue ?? container?.dataset.stationId ?? '',
                stationName: otpButton.dataset.stationNameValue || container?.dataset.stationName || '',
                agentName: otpButton.dataset.agentNameValue || 'assigned agent',
                agentPhone: otpButton.dataset.agentPhoneValue || '',
                otpExpired: otpButton.dataset.otpExpiredValue === '1' || container?.dataset.otpExpired === '1',
                batchCheck,
            });
            return;
        }

        const createBtn = event.target.closest('[data-create-return-pickup]');
        if (createBtn) {
            if (createBtn.disabled) return;
            const container = createBtn.closest('[data-return-item]');
            const clickedPackageId = createBtn.dataset.returnedPackageId || container?.dataset.returnItem || null;
            const clickedStationKey = (container?.dataset.stationName || '').trim().toLowerCase();

            const checkedIds = selectedPackageIds().filter((pkgId) => {
                if (isAdminCrossStationMode()) return true;
                const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
                return (row?.dataset.stationName || '').trim().toLowerCase() === clickedStationKey;
            });
            const targetIds = checkedIds.length > 1
                ? [...new Set([String(clickedPackageId), ...checkedIds])]
                : [String(clickedPackageId)];
            openCreatePickupModalForPackages(targetIds);
            return;
        }

        const editButton = event.target.closest('[data-edit-return-pickup]');
        if (!editButton) return;

        const container = editButton.closest('[data-return-item]');
        const clickedPackageId = editButton.dataset.returnedPackageId || container?.dataset.returnItem || null;

        activeReturnedPackageId = clickedPackageId;
        activeTargetPackageIds = clickedPackageId ? [String(clickedPackageId)] : [];
        pickupSelectedBanner?.classList.add('hidden');

        pickupEditForm.dataset.mode = 'edit';
        pickupEditId.value = editButton.dataset.pickupId;
        pickupEditTitle.textContent = 'Edit pickup details';
        savePickupEditButton.textContent = 'Save pickup details';
        document.getElementById('return-pickup-agent-name').value = editButton.dataset.agentNameValue || '';
        document.getElementById('return-pickup-agent-phone').value = editButton.dataset.agentPhoneValue || '';
        document.getElementById('return-pickup-agent-id').value = editButton.dataset.agentIdDetailsValue || '';
        pickupEditError.classList.add('hidden');
        pickupEditModal.classList.remove('hidden');
        pickupEditModal.classList.add('flex');
        document.getElementById('return-pickup-agent-name').focus();
    });

    otpForm?.addEventListener('submit', async (event) => {
        event.preventDefault();

        const currentChecked = selectedPackageIds();
        const candidateIds = [
            ...new Set([
                ...currentChecked,
                ...(activeReturnedPackageId ? [String(activeReturnedPackageId)] : []),
            ]),
        ];

        const ownershipCheck = validateOperatorStationOwnership(candidateIds);
        if (!ownershipCheck.valid) {
            otpErrorBox.textContent = ownershipCheck.message;
            otpErrorBox.classList.remove('hidden');
            showTopErrorAlert(ownershipCheck.message, { unauthorizedIds: ownershipCheck.unauthorizedIds });
            return;
        }

        const linehaulCheck = validateLinehaulConsistency(candidateIds);
        if (!linehaulCheck.valid) {
            otpErrorBox.textContent = linehaulCheck.message;
            otpErrorBox.classList.remove('hidden');
            showTopErrorAlert(linehaulCheck.message, { packageIds: candidateIds });
            return;
        }

        const batchCheck = findMissingOtpBatchSiblings(currentChecked, activeReturnedPackageId);
        if (batchCheck.hasMissing) {
            showIncompleteBatchWarning(batchCheck);
            otpErrorBox.textContent =
                `Please select all order numbers awaiting this OTP (${batchCheck.missingTrackingNumbers.join(', ')}) before confirming handover.`;
            otpErrorBox.classList.remove('hidden');
            return;
        }

        submitOtpButton.disabled = true;
        submitOtpButton.textContent = 'Verifying...';
        otpErrorBox.classList.add('hidden');

        try {
            const endpoint = verifyOtpUrlTemplate.replace('__PICKUP_ID__', encodeURIComponent(otpPickupIdInput.value));

            const matchingCheckedIds = [...new Set([
                ...currentChecked.filter((pkgId) => {
                    const row = document.querySelector(`[data-return-item="${CSS.escape(String(pkgId))}"]`);
                    if (!row) return false;
                    const rowAgentPhone = (row.dataset.agentPhoneAttr || '').trim().toLowerCase();
                    return !activeOtpAgentPhone || rowAgentPhone === activeOtpAgentPhone;
                }),
                ...(activeReturnedPackageId ? [String(activeReturnedPackageId)] : []),
            ])].map((id) => Number(id));

            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({
                    otp: otpCodeInput.value.trim(),
                    otp_code: otpCodeInput.value.trim(),
                    package_ids: matchingCheckedIds,
                }),
            });
            const result = await parseJsonSafe(response, 'returns-otp-verify');

            if (!response.ok) {
                logClientError('otp-verify', 'Request failed', { endpoint, status: response.status, result });
            }

            if (response.status === 422 && result.otp_expired) {
                showExpiredNotice(result.message || 'This handover OTP has expired. Click Resend OTP below to get a fresh code.');
                if (activeReturnedPackageId) {
                    document.querySelectorAll(`[data-return-item="${CSS.escape(activeReturnedPackageId)}"]`).forEach((item) => {
                        item.dataset.otpExpired = '1';
                    });
                }
                throw new Error(result.message || 'This handover OTP has expired.');
            }

            if (response.status === 422 && result.incomplete_otp_batch) {
                const requiredIds = Array.isArray(result.required_package_ids)
                    ? result.required_package_ids.map((id) => String(id))
                    : [];
                const missingIds = Array.isArray(result.missing_package_ids)
                    ? result.missing_package_ids.map((id) => String(id))
                    : [];
                const missingTrackings = Array.isArray(result.missing_tracking_numbers)
                    ? result.missing_tracking_numbers
                    : [];

                showIncompleteBatchWarning({
                    hasMissing: true,
                    allBatchIds: requiredIds,
                    missingIds,
                    missingTrackingNumbers: missingTrackings,
                });

                throw new Error(result.message || 'Please select all order numbers awaiting this OTP before confirming.');
            }

            if (!response.ok) {
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'Invalid or expired handover OTP.');
            }

            const verifiedIds = Array.isArray(result.package_ids) && result.package_ids.length > 0
                ? result.package_ids.map((id) => String(id))
                : (activeReturnedPackageId ? [String(activeReturnedPackageId)] : []);

            verifiedIds.forEach((pkgId) => {
                document.querySelectorAll(`[data-return-item="${CSS.escape(pkgId)}"]`).forEach((item) => {
                    item.dataset.otpVerified = '1';
                    item.dataset.otpSent = '0';
                    item.dataset.otpExpired = '0';
                    item.dataset.otpBatchKey = '';

                    const pickupContainer = item.querySelector('[data-pickup-container]');
                    if (pickupContainer) {
                        markPickupVerified(pickupContainer);
                    }

                    const statusBadge = item.querySelector('[data-package-status-badge]');
                    if (statusBadge) {
                        statusBadge.textContent = 'Returned to Jumia Network';
                    }

                    const checkbox = item.querySelector('.return-package-checkbox');
                    if (checkbox) {
                        checkbox.checked = false;
                        checkbox.disabled = true;
                        checkbox.dataset.lockedCompleted = '1';
                        checkbox.classList.add('opacity-50', 'cursor-not-allowed');
                        const selectionCell = checkbox.closest('[data-selection-cell]');
                        if (selectionCell && !selectionCell.querySelector('[data-sent-badge]') && !selectionCell.querySelector('[data-verified-badge]')) {
                            const verifiedLabel = document.createElement('span');
                            verifiedLabel.dataset.verifiedBadge = '';
                            verifiedLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                            verifiedLabel.textContent = 'Verified';
                            selectionCell.appendChild(verifiedLabel);
                        }
                    }

                    if (result.report_emailed && result.recipient) {
                        item.dataset.sendState = 'sent';
                        const selectionCell = checkbox?.closest('[data-selection-cell]');
                        if (selectionCell && !selectionCell.querySelector('[data-sent-badge]')) {
                            selectionCell.querySelector('[data-verified-badge]')?.remove();
                            const sentLabel = document.createElement('span');
                            sentLabel.dataset.sentBadge = '';
                            sentLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                            sentLabel.textContent = 'Sent';
                            selectionCell.appendChild(sentLabel);
                        }
                        const recipientCell = item.querySelector('[data-report-recipient-cell]');
                        if (recipientCell) {
                            renderSentRecipient(recipientCell, result);
                        }
                    }
                });
                refreshSearchBlobForPackage(pkgId);
            });

            updateSelection();
            applyFilters();

            showTopSuccessAlert(result.message || 'Handover OTP verified and pickup details locked.');
            closeOtpModal();
        } catch (error) {
            logClientError('otp-verify', 'Error', { error: error?.message || error });
            otpErrorBox.textContent = error.message || 'A network error prevented verifying the OTP.';
            otpErrorBox.classList.remove('hidden');
        } finally {
            submitOtpButton.disabled = false;
            submitOtpButton.textContent = 'Confirm Handover';
        }
    });

    pickupEditForm?.addEventListener('submit', async (event) => {
        event.preventDefault();
        savePickupEditButton.disabled = true;
        savePickupEditButton.textContent = 'Saving...';
        pickupEditError.classList.add('hidden');

        const mode = pickupEditForm.dataset.mode;

        if (mode === 'bulk-create') {
            const ownershipCheck = validateOperatorStationOwnership(activeTargetPackageIds);
            if (!ownershipCheck.valid) {
                pickupEditError.textContent = ownershipCheck.message;
                pickupEditError.classList.remove('hidden');
                showTopErrorAlert(ownershipCheck.message, { unauthorizedIds: ownershipCheck.unauthorizedIds });
                savePickupEditButton.disabled = false;
                savePickupEditButton.textContent = 'Assign agent and send OTP';
                return;
            }

            const linehaulCheck = validateLinehaulConsistency(activeTargetPackageIds);
            if (!linehaulCheck.valid) {
                pickupEditError.textContent = linehaulCheck.message;
                pickupEditError.classList.remove('hidden');
                showTopErrorAlert(linehaulCheck.message, { packageIds: activeTargetPackageIds });
                savePickupEditButton.disabled = false;
                savePickupEditButton.textContent = 'Assign agent and send OTP';
                return;
            }
        }

        try {
            let endpoint;
            let method;
            let payload;

            if (mode === 'edit') {
                endpoint = updatePickupUrlTemplate.replace('__PICKUP_ID__', encodeURIComponent(pickupEditId.value));
                method = 'PATCH';
                payload = {
                    agent_name: document.getElementById('return-pickup-agent-name').value.trim(),
                    agent_phone: document.getElementById('return-pickup-agent-phone').value.trim(),
                    agent_id_details: document.getElementById('return-pickup-agent-id').value.trim(),
                };
            } else if (mode === 'bulk-create') {
                const allowCrossStation = Boolean(isAdminAccount && adminMassAssignToggle?.checked && adminBulkCreatePickupUrl);
                endpoint = allowCrossStation
                    ? adminBulkCreatePickupUrl
                    : operationsBulkCreatePickupUrl;
                method = 'POST';
                payload = {
                    package_ids: activeTargetPackageIds.map((id) => Number(id)),
                    agent_name: document.getElementById('return-pickup-agent-name').value.trim(),
                    agent_phone: document.getElementById('return-pickup-agent-phone').value.trim(),
                    agent_id_details: document.getElementById('return-pickup-agent-id').value.trim(),
                    allow_cross_station: allowCrossStation,
                };
            } else {
                endpoint = createPickupUrlTemplate.replace('__RETURNED_PACKAGE_ID__', encodeURIComponent(activeReturnedPackageId));
                method = 'POST';
                payload = {
                    agent_name: document.getElementById('return-pickup-agent-name').value.trim(),
                    agent_phone: document.getElementById('return-pickup-agent-phone').value.trim(),
                    agent_id_details: document.getElementById('return-pickup-agent-id').value.trim(),
                };
            }

            const response = await fetch(endpoint, {
                method,
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify(payload),
            });
            const result = await parseJsonSafe(response, 'returns-pickup');

            if (!response.ok) {
                logClientError('pickup-submit', 'Request failed', {
                    mode,
                    endpoint,
                    status: response.status,
                    code: result.code || null,
                    unauthorized_package_ids: result.unauthorized_package_ids || null,
                    result,
                });
            }

            if (response.status === 409 && result.otp_already_sent && result.pickup_id) {
                if (result.returned_package_id && result.pickup) {
                    document.querySelectorAll(`[data-return-item="${CSS.escape(String(result.returned_package_id))}"]`).forEach((item) => {
                        const container = item.querySelector('[data-pickup-container]');
                        if (container) {
                            renderPickupContainer(container, result.pickup, result.pickup_id, result.returned_package_id);
                        }
                    });
                }

                const targetPkgId = String(result.returned_package_id || activeReturnedPackageId || '');
                const batchCheck = findMissingOtpBatchSiblings(selectedPackageIds(), targetPkgId);

                closePickupEditModal();
                updateSelection();
                openVerifyOtpModalWithContext({
                    pickupId: String(result.pickup_id),
                    returnedPackageId: targetPkgId,
                    stationId: result.station_id ?? '',
                    stationName: result.station_name || '',
                    agentName: result.pickup?.agent_name || '',
                    agentPhone: result.pickup?.agent_phone || '',
                    otpExpired: Boolean(result.pickup?.otp_expired),
                    batchCheck,
                });
                otpErrorBox.textContent = result.message || 'OTP already sent for this package.';
                otpErrorBox.classList.remove('hidden');
                return;
            }

            if (!response.ok) {
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'Pickup details could not be updated.');
            }

            if (result.pickups_by_package && typeof result.pickups_by_package === 'object') {
                const batchPkgIds = Object.keys(result.pickups_by_package);
                const clientBatchKey = batchPkgIds.length > 1
                    ? `batch-${result.pickup_id || batchPkgIds.join('-')}`
                    : '';

                Object.entries(result.pickups_by_package).forEach(([pkgId, info]) => {
                    document.querySelectorAll(`[data-return-item="${CSS.escape(String(pkgId))}"]`).forEach((item) => {
                        const container = item.querySelector('[data-pickup-container]');
                        if (container) {
                            renderPickupContainer(container, info, info.pickup_id, pkgId);
                        }
                        if (clientBatchKey) {
                            item.dataset.otpBatchKey = clientBatchKey;
                        }
                    });
                    refreshSearchBlobForPackage(pkgId);
                });
            } else if (activeReturnedPackageId) {
                document.querySelectorAll(`[data-return-item="${CSS.escape(String(activeReturnedPackageId))}"]`).forEach((item) => {
                    const container = item.querySelector('[data-pickup-container]');
                    if (container) {
                        renderPickupContainer(container, result.pickup, result.pickup_id, activeReturnedPackageId);
                    }
                });
                refreshSearchBlobForPackage(activeReturnedPackageId);
            }

            showTopSuccessAlert(result.message);
            closePickupEditModal();
            updateSelection();
        } catch (error) {
            logClientError('pickup-submit', 'Error', { mode, error: error?.message || error });
            pickupEditError.textContent = error.message || 'A network error prevented updating the pickup details.';
            pickupEditError.classList.remove('hidden');
        } finally {
            savePickupEditButton.disabled = false;
            savePickupEditButton.textContent = mode === 'edit' ? 'Save pickup details' : 'Assign agent and send OTP';
        }
    });

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        sendButton.disabled = true;
        sendButton.textContent = 'Sending...';
        errorBox.classList.add('hidden');

        try {
            const sentPackageIds = selectedPackageIds();
            const ownershipCheck = validateOperatorStationOwnership(sentPackageIds);
            if (!ownershipCheck.valid) {
                throw new Error(ownershipCheck.message);
            }

            const response = await fetch(sendUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                },
                body: JSON.stringify({ package_ids: sentPackageIds, contact: contactInput.value.trim() }),
            });
            const result = await parseJsonSafe(response, 'returns-send-contact');
            if (!response.ok) {
                logClientError('send-contact', 'Request failed', { sendUrl, status: response.status, result });
                const validationError = result.errors ? Object.values(result.errors).flat()[0] : null;
                throw new Error(validationError || result.message || 'The package list could not be sent.');
            }

            showTopSuccessAlert(result.message);

            const confirmedIds = Array.isArray(result.package_ids) && result.package_ids.length > 0
                ? result.package_ids.map((id) => String(id))
                : sentPackageIds;

            confirmedIds.forEach((packageId) => {
                document.querySelectorAll(`[data-return-item="${CSS.escape(packageId)}"]`).forEach((item) => {
                    item.dataset.sendState = 'sent';

                    const checkbox = item.querySelector('.return-package-checkbox');
                    if (checkbox) {
                        checkbox.checked = false;
                        checkbox.disabled = true;
                        checkbox.dataset.lockedCompleted = '1';
                        checkbox.classList.remove('opacity-40', 'cursor-not-allowed');
                        const selectionCell = checkbox.closest('[data-selection-cell]');
                        if (selectionCell && !selectionCell.querySelector('[data-sent-badge]')) {
                            selectionCell.querySelector('[data-verified-badge]')?.remove();
                            const sentLabel = document.createElement('span');
                            sentLabel.dataset.sentBadge = '';
                            sentLabel.className = 'block mt-1 text-[10px] font-semibold uppercase text-emerald-700';
                            sentLabel.textContent = 'Sent';
                            selectionCell.appendChild(sentLabel);
                        }
                    }

                    const recipientCell = item.querySelector('[data-report-recipient-cell]');
                    if (recipientCell) {
                        renderSentRecipient(recipientCell, result);
                    }
                });
                refreshSearchBlobForPackage(packageId);
            });

            if (selectAll) selectAll.checked = false;
            updateSelection();
            applyFilters();
            closeModal();
        } catch (error) {
            logClientError('send-contact', 'Error', { error: error?.message || error });
            errorBox.textContent = error.message || 'A network error prevented sending the package list.';
            errorBox.classList.remove('hidden');
        } finally {
            sendButton.disabled = false;
            sendButton.textContent = 'Send Package List';
        }
    });

    updateSelection();
    applyFilters();
    pollReturnsLive();
    setInterval(pollReturnsLive, 3000);
})();
</script>
@endsection