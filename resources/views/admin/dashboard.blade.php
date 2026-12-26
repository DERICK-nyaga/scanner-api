@extends('layouts.app')

@section('title', 'PickUp Hub | Station Admin Dashboard')

@section('content')
@php
    $dashboardUser = auth()->guard('station')->user()
        ?? auth()->guard('web')->user()
        ?? request()->user();
    $dashboardRole = strtolower(trim((string) ($dashboardUser->role ?? '')));
    $isSuperAdmin = $dashboardRole === 'superadmin';
    $isOnAdminDashboard = request()->is('admin/dashboard')
        || request()->routeIs('admin.dashboard')
        || request()->routeIs('admin.dashboard.*');
@endphp

<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
    <!-- PAGE HEADER -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span style="background-color: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;" class="border text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Control Panel</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-chart-line" style="color: #2563eb;"></i> Station Admin Dashboard
            </h1>
            <p class="text-xs text-slate-600 mt-0.5">Manage live manifests, reverse logistics, audit snapshots, and operator controls.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @if($isSuperAdmin && ! $isOnAdminDashboard)
                <a href="{{ url('/admin/dashboard') }}" style="background-color: #0f172a; color: #ffffff;" class="hover:opacity-95 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                    <i class="fa-solid fa-gauge-high"></i> Admin Dashboard
                </a>
            @endif
            <a href="/app/" target="_blank" style="background-color: #0f172a; color: #ffffff;" class="hover:opacity-95 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-box-open"></i> Open Station PWA Scanner
            </a>
            <a href="{{ route('jumiapaypost.index') }}" style="background-color: #ea580c; color: #ffffff;" class="hover:opacity-95 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-clipboard-check"></i> JumiaPayPost Tracker
            </a>
            <a href="{{ url('/station-payments') }}" style="background-color: #0d9488; color: #ffffff;" class="hover:opacity-95 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-money-bill-wave"></i> Station Payments
            </a>
            <a href="{{ route('admin.historical.master') }}" style="background-color: #ffffff; color: #1e293b; border-color: #cbd5e1;" class="border hover:bg-slate-50 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left"></i> Historical Master Lists
            </a>
            <a href="{{ route('admin.stations.index') }}" style="background-color: #2563eb; color: #ffffff;" class="hover:opacity-95 text-xs font-semibold px-3.5 py-2 rounded-lg shadow-sm transition flex items-center gap-2">
                <i class="fa-solid fa-building-shield"></i> Manage Stations
            </a>
        </div>
    </div>

    <!-- SESSION FEEDBACK ALERTS -->
    @if(session('success'))
        <div style="background-color: #ecfdf5; border-color: #a7f3d0; color: #065f46;" class="border px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-check text-sm"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" class="font-bold" onclick="this.parentElement.remove()">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div style="background-color: #fef2f2; border-color: #fecaca; color: #991b1b;" class="border px-4 py-3 rounded-xl text-xs flex justify-between items-center shadow-sm">
            <div class="flex items-center gap-2">
                <i class="fa-solid fa-circle-exclamation text-sm"></i>
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" class="font-bold" onclick="this.parentElement.remove()">&times;</button>
        </div>
    @endif

    <!-- QUICK ACCESS METRIC / NAVIGATION CARDS -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">

        <!-- Station Payment Breakdowns & Contacts -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-teal-400 transition group">
            <div>
                <div style="background-color: #ccfbf1; color: #0f766e;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Station Payments</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">Upload monthly station payment breakdowns, auto-match contacts, and mark payouts as paid.</p>
            </div>
            <a href="{{ url('/station-payments') }}" style="background-color: #0d9488; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>Open Payments</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- JumiaPayPost Package & Aging Tracker -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-orange-400 transition group">
            <div>
                <div style="background-color: #ffedd5; color: #c2410c;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-clipboard-check"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">JumiaPayPost Tracker</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">Upload masterlists to detect picked, paid, ID/Passport notes, and 7+ day aging packages.</p>
            </div>
            <a href="{{ route('jumiapaypost.index') }}" style="background-color: #ea580c; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>Open JumiaPayPost</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Returns & Jumia Reverse Logistics Portal -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-rose-400 transition group">
            <div>
                <div style="background-color: #ffe4e6; color: #be123c;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-rotate-left"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Returns & OTP Portal</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">Manage packages returning to Jumia network, assign pickup agents, and verify OTP codes.</p>
            </div>
            <a href="{{ route('operations.returns.index') }}" style="background-color: #e11d48; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>Open Returns Portal</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Published & Locked Audit Logs -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-emerald-400 transition group">
            <div>
                <div style="background-color: #d1fae5; color: #047857;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-shield-halved"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Published Audit Logs</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">View historical daily scan snapshots for auditing and reference.</p>
            </div>
            <a href="{{ route('admin.audit.logs') }}" style="background-color: #059669; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View Audit Logs</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Delivery Notes / Waybills -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-blue-400 transition group">
            <div>
                <div style="background-color: #dbeafe; color: #1d4ed8;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-file-lines"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">Delivery Notes / Waybills</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">Upload and review waybills and dispatch files for station packages.</p>
            </div>
            <a href="{{ route('operations.delivery-notes.index') }}" style="background-color: #2563eb; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View Delivery Notes</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

        <!-- Customer SMS Notification History -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 flex flex-col justify-between hover:border-amber-400 transition group">
            <div>
                <div style="background-color: #fef3c7; color: #b45309;" class="w-10 h-10 rounded-xl flex items-center justify-center text-lg mb-4 group-hover:scale-110 transition">
                    <i class="fa-solid fa-comments"></i>
                </div>
                <h3 class="text-sm font-bold text-slate-900">SMS Reminder Logs</h3>
                <p class="text-xs text-slate-600 mt-1 leading-relaxed">Track customer reminder messages, expiration alerts, and delivery statuses.</p>
            </div>
            <a href="{{ route('admin.sms.logs') }}" style="background-color: #d97706; color: #ffffff;" class="mt-6 w-full hover:opacity-95 text-xs font-semibold py-2.5 px-4 rounded-lg text-center transition flex items-center justify-center gap-1.5">
                <span>View SMS History</span>
                <i class="fa-solid fa-arrow-right text-[10px]"></i>
            </a>
        </div>

    </div>

    <!-- STATION DISCREPANCY REPORT PREVIEW, DISPATCH, CSV EXPORT & HISTORY CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
            <div>
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation" style="color: #d97706;"></i> Station Discrepancy Report
                </h3>
                <p class="text-xs text-slate-600 mt-1">
                    Preview active scans against a station's master list before sending or exporting to CSV. Any scan code format is accepted.
                </p>
            </div>
            <div id="discrepancyMetaBadge" style="background-color: #f1f5f9; color: #334155;" class="text-[11px] font-semibold px-3 py-1.5 rounded-lg">
                Select a station to load preview
            </div>
        </div>

        <div id="discrepancyAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Select Station</label>
                <select id="discrepancyStationSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="" disabled selected>Select station...</option>
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}" data-email="{{ $station->email ?? $station->manager_email ?? '' }}">
                            {{ $station->unique_identifier }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Recipient Email or Phone</label>
                <input
                    type="text"
                    id="discrepancyRecipientInput"
                    placeholder="manager@example.com or +2547..."
                    class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white"
                >
            </div>

            <div class="md:col-span-4 flex flex-wrap sm:flex-nowrap gap-2">
                <button type="button" id="previewDiscrepancyBtn" style="background-color: #ffffff; color: #1e293b; border-color: #cbd5e1;" class="flex-1 border hover:bg-slate-50 font-semibold py-2.5 px-3 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-eye"></i>
                    <span>Preview</span>
                </button>
                <button type="button" id="sendDiscrepancyBtn" style="background-color: #0d9488; color: #ffffff;" class="flex-1 hover:opacity-95 disabled:opacity-50 disabled:cursor-not-allowed font-semibold py-2.5 px-3 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5" disabled>
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Send Report</span>
                </button>
                <button type="button" id="exportDiscrepancyCsvBtn" style="background-color: #0f172a; color: #ffffff;" class="hover:opacity-95 disabled:opacity-50 disabled:cursor-not-allowed font-semibold py-2.5 px-3 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5" disabled>
                    <i class="fa-solid fa-file-csv"></i>
                    <span>CSV</span>
                </button>
            </div>
        </div>

        <!-- Summary & Omitted Scans Box -->
        <div id="discrepancySummaryBox" class="hidden mt-4 p-4 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-800 space-y-1.5">
            <div><strong>Missing Items:</strong> <span id="discMissingList" style="color: #be123c;" class="font-mono font-semibold">None</span></div>
            <div><strong>Unexpected Items:</strong> <span id="discUnexpectedList" style="color: #b45309;" class="font-mono font-semibold">None</span></div>
            <div><strong>Omitted / Filtered Scans:</strong> <span id="discFilteredList" class="font-mono text-slate-600">None</span></div>
        </div>

        <!-- Discrepancy Preview Table -->
        <div class="mt-5">
            <div class="flex items-center justify-between mb-2">
                <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Reconciliation Preview Table</h4>
                <span id="discrepancyPreviewCount" class="text-[11px] font-medium text-slate-600">0 rows</span>
            </div>
            <div class="border border-slate-200 rounded-xl overflow-hidden">
                <div class="overflow-x-auto max-h-[300px]">
                    <table class="w-full text-left text-xs" id="discrepancyPreviewTable">
                        <thead class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider border-b border-slate-200 sticky top-0">
                            <tr>
                                <th class="p-3">Code</th>
                                <th class="p-3">Type</th>
                                <th class="p-3">Detail</th>
                            </tr>
                        </thead>
                        <tbody id="discrepancyPreviewTbody" class="divide-y divide-slate-100 text-slate-800">
                            <tr>
                                <td colspan="3" class="p-6 text-center text-slate-500">
                                    Select a station above to preview discrepancies before sending or exporting.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Discrepancy Report & CSV Export History Table with Channel/Action Filter -->
        <div class="mt-6 pt-6 border-t border-slate-200" id="discrepancyHistorySection">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-3">
                <div>
                    <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Sent Report &amp; CSV Export History</h4>
                    <p class="text-[11px] text-slate-600">Audit log of dispatched discrepancy reports and CSV downloads for the selected station.</p>
                </div>
                <div class="flex items-center gap-2">
                    <select id="discrepancyHistoryActionFilter" class="px-3 py-1.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white" aria-label="Filter report and export history by channel or action">
                        <option value="all">All Channels / Actions</option>
                        <option value="email">Email</option>
                        <option value="phone">Phone (SMS)</option>
                        <option value="log">System Log</option>
                        <option value="csv_export">CSV Export</option>
                    </select>
                    <span id="discrepancyHistoryCount" class="text-[11px] font-medium text-slate-600 whitespace-nowrap">0 records</span>
                </div>
            </div>

            <div class="border border-slate-200 rounded-xl overflow-hidden">
                <div class="overflow-x-auto max-h-[260px]">
                    <table class="w-full text-left text-xs" id="discrepancyHistoryTable">
                        <thead class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider border-b border-slate-200 sticky top-0">
                            <tr>
                                <th class="p-3">When</th>
                                <th class="p-3">Channel / Recipient</th>
                                <th class="p-3">Summary</th>
                            </tr>
                        </thead>
                        <tbody id="discrepancyHistoryTbody" class="divide-y divide-slate-100 text-slate-800">
                            <tr>
                                <td colspan="3" class="p-6 text-center text-slate-500">
                                    Select a station to view report and CSV export history.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- STATION MANIFEST NOTES & REMARKS (ADMIN MANAGED) -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-note-sticky" style="color: #0d9488;"></i> Station Manifest Notes & Remarks
            </h3>
            <p class="text-xs text-slate-600 mt-1">Attach notes or handling instructions to any tracking number across any station manifest.</p>
        </div>

        <div id="adminNoteAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Select Station</label>
                <select id="adminNoteStation" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white">
                    <option value="" disabled selected>Select station...</option>
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-3">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Tracking Number</label>
                <input type="text" id="adminNoteCode" placeholder="Enter any tracking code..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 font-mono focus:ring-2 focus:ring-blue-500 bg-white">
            </div>
            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Administrative Note</label>
                <input type="text" id="adminNoteText" placeholder="Enter note remark..." class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white">
            </div>
            <div class="md:col-span-2">
                <button type="button" id="saveAdminNoteBtn" style="background-color: #0d9488; color: #ffffff;" class="w-full hover:opacity-95 font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save Note</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ADMIN BATCH SAVE & ARCHIVE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-box-archive" style="color: #d97706;"></i> Admin Batch Save & Archive
            </h3>
            <p class="text-xs text-slate-600 mt-1">Save current active scans for reference and reset the active board for your next import.</p>
        </div>
        <form action="{{ route('admin.batch.save') }}" method="POST" onsubmit="return confirm('Save this batch and reset active scans and the active master list for this station?');">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-8">
                    <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Select Station Batch to Archive & Reset</label>
                    <select name="station_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white" required>
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-4">
                    <button type="submit" style="background-color: #0f172a; color: #ffffff;" class="w-full hover:opacity-95 font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <span>Save Batch & Reset Page</span>
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- MASTER LIST REAL-TIME MANAGEMENT & RESET CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-6">
            <div>
                <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                    <i class="fa-solid fa-list-check" style="color: #2563eb;"></i> Station Master List & Real-Time Reset
                </h3>
                <p class="text-xs text-slate-600 mt-1">Upload any CSV/text list, inspect active packages in real time, or reset the master list when needed.</p>
            </div>
            <div>
                <a href="{{ route('admin.scan.logs') }}" style="background-color: #f1f5f9; color: #1e293b;" class="inline-flex items-center gap-1.5 text-xs font-semibold hover:bg-slate-200 px-3 py-2 rounded-lg transition">
                    <i class="fa-solid fa-scroll"></i> Retrieve Historical Scan Logs
                </a>
            </div>
        </div>

        <div id="masterListAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Station Selector & Upload Box -->
            <div class="lg:col-span-4 space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Select Station to Inspect</label>
                    <select id="masterStationSelect" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white">
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-3">
                    <h4 class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                        <i class="fa-solid fa-file-arrow-up" style="color: #2563eb;"></i> Upload New Master List
                    </h4>
                    <form id="masterUploadForm" action="{{ route('admin.master.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <input type="hidden" name="station_id" id="formStationId">
                        <div>
                            <input type="file" name="file" id="masterUploadFile" class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-100 file:text-blue-800 hover:file:bg-blue-200 cursor-pointer border border-slate-300 rounded-lg bg-white" accept="*/*">
                        </div>
                        <button type="submit" id="masterUploadSubmitBtn" style="background-color: #2563eb; color: #ffffff;" class="w-full hover:opacity-95 font-semibold py-2 px-3 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-1.5">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <span>Save & Import Master List</span>
                        </button>
                    </form>

                    <button type="button" id="clearMasterBtn" style="background-color: #ffe4e6; color: #be123c; border-color: #fecdd3;" class="w-full hover:opacity-90 font-semibold py-2 px-3 rounded-lg text-xs border transition flex items-center justify-center gap-1.5 disabled:opacity-50 disabled:cursor-not-allowed" disabled>
                        <i class="fa-solid fa-trash-can"></i>
                        <span>Clear / Reset Master List (Blank)</span>
                    </button>
                </div>
            </div>

            <!-- Real-Time Master List Preview Table -->
            <div class="lg:col-span-8 flex flex-col">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">
                    Live Master List Preview (<span id="masterCount" style="color: #2563eb;" class="font-bold">0</span> items loaded)
                </label>
                <div class="flex-1 border border-slate-200 rounded-xl bg-white overflow-hidden flex flex-col min-h-[250px]">
                    <div class="overflow-x-auto flex-1 max-h-[320px]">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider border-b border-slate-200 sticky top-0">
                                <tr>
                                    <th class="p-3">#</th>
                                    <th class="p-3">Tracking Number</th>
                                    <th class="p-3">Hub</th>
                                    <th class="p-3">Aging</th>
                                    <th class="p-3">Arrival Date</th>
                                </tr>
                            </thead>
                            <tbody id="masterTableBody" class="divide-y divide-slate-100 text-slate-800">
                                <tr>
                                    <td colspan="5" class="p-8 text-center text-slate-500">Select a station above to view its live master list.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- PUBLISH AUDIT LOG CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <h3 class="text-base font-bold text-slate-900 mb-1 flex items-center gap-2">
            <i class="fa-solid fa-lock text-slate-800"></i> Publish Daily Audit Log
        </h3>
        <p class="text-xs text-slate-600 mb-4">Record a daily scan log snapshot for the selected date.</p>

        <form action="{{ route('admin.audit.publish') }}" method="POST">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-9">
                    <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Select Audit Date</label>
                    <input type="date" name="audit_date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" style="background-color: #0f172a; color: #ffffff;" class="w-full hover:opacity-95 font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition">
                        Publish Audit Log
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- STATION SECURITY & ACCESS CONTROL MANAGEMENT CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <div class="mb-4">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-shield-cat" style="color: #2563eb;"></i> Station Security & Access Controls
            </h3>
            <p class="text-xs text-slate-600 mt-1">Configure manual entry or operator options across one, multiple, or all distribution stations.</p>
        </div>

        <div id="securityAlert" class="hidden rounded-xl p-3 text-xs mb-4"></div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-6 items-center">
            <div class="md:col-span-5 space-y-2">
                <div class="flex justify-between items-center">
                    <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider">Select Target Station(s)</label>
                    <div class="flex items-center gap-1.5">
                        <input class="w-3.5 h-3.5 text-blue-600 rounded border-slate-300 focus:ring-blue-500 cursor-pointer" type="checkbox" id="selectAllStations">
                        <label for="selectAllStations" class="text-xs font-medium text-slate-700 cursor-pointer select-none">Select All</label>
                    </div>
                </div>
                <select id="securityStationSelect" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 bg-white" multiple size="5">
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}">{{ $station->unique_identifier }}</option>
                    @endforeach
                </select>
                <p class="text-[11px] text-slate-500">Hold Ctrl (Windows) or Cmd (Mac) to select multiple stations.</p>
            </div>

            <div class="md:col-span-7 space-y-4">
                <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between gap-4">
                    <div>
                        <h4 class="text-xs font-bold text-slate-900">Disable Manual Type-in for Normal Users</h4>
                        <p class="text-[11px] text-slate-600 mt-0.5">Optional toggle for manual typing behavior on selected stations.</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" id="disableManualToggle" class="sr-only peer">
                        <div class="w-9 h-5 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-600"></div>
                    </label>
                </div>

                <button id="saveSecurityBtn" style="background-color: #2563eb; color: #ffffff;" class="w-full hover:opacity-95 font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save & Broadcast Security Changes</span>
                </button>
            </div>
        </div>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const discrepancyStationSelect = document.getElementById('discrepancyStationSelect');
    const discrepancyRecipientInput = document.getElementById('discrepancyRecipientInput');
    const previewDiscrepancyBtn = document.getElementById('previewDiscrepancyBtn');
    const sendDiscrepancyBtn = document.getElementById('sendDiscrepancyBtn');
    const exportDiscrepancyCsvBtn = document.getElementById('exportDiscrepancyCsvBtn');
    const discrepancyAlert = document.getElementById('discrepancyAlert');
    const discrepancyMetaBadge = document.getElementById('discrepancyMetaBadge');
    const discrepancySummaryBox = document.getElementById('discrepancySummaryBox');
    const discMissingList = document.getElementById('discMissingList');
    const discUnexpectedList = document.getElementById('discUnexpectedList');
    const discFilteredList = document.getElementById('discFilteredList');
    const discrepancyPreviewTbody = document.getElementById('discrepancyPreviewTbody');
    const discrepancyPreviewCount = document.getElementById('discrepancyPreviewCount');
    const discrepancyHistoryTbody = document.getElementById('discrepancyHistoryTbody');
    const discrepancyHistoryCount = document.getElementById('discrepancyHistoryCount');
    const discrepancyHistoryActionFilter = document.getElementById('discrepancyHistoryActionFilter');

    let latestDiscrepancyPreview = null;
    let latestDiscrepancyHistory = [];
    let resolvedAdminBase = null;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatArrivalDate(rawDate) {
        if (!rawDate) return '-';
        const dt = new Date(rawDate);
        if (Number.isNaN(dt.getTime())) return String(rawDate);
        return dt.toISOString().slice(0, 10);
    }

    function getCsrfHeaders(accept = 'application/json') {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        return {
            'Accept': accept,
            'X-Requested-With': 'XMLHttpRequest',
            ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        };
    }

    function showDiscrepancyAlert(message, type = 'success') {
        if (!discrepancyAlert) return;
        discrepancyAlert.className = type === 'success'
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        discrepancyAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${escapeHtml(message)}</span>`;
        discrepancyAlert.classList.remove('hidden');
        setTimeout(() => discrepancyAlert.classList.add('hidden'), 6000);
    }

    function getSelectedHistoryAction() {
        return (discrepancyHistoryActionFilter?.value || 'all').trim().toLowerCase() || 'all';
    }

    async function fetchAdminJson(stationId, suffix, options = {}) {
        const url = `/api/admin/stations/${encodeURIComponent(stationId)}/discrepancy-report${suffix}`;
        const res = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                ...getCsrfHeaders('application/json'),
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(options.headers || {}),
            },
        });

        const contentType = (res.headers.get('content-type') || '').toLowerCase();
        const rawText = await res.text();

        if (!contentType.includes('application/json')) {
            const snippet = rawText.replace(/\s+/g, ' ').trim().slice(0, 180);
            throw new Error(`Expected JSON from ${url} (HTTP ${res.status}), got ${contentType || 'unknown'}: ${snippet}`);
        }

        const parsed = rawText ? JSON.parse(rawText) : {};
        if (!res.ok) {
            throw new Error(parsed.message || `Request to ${url} failed with HTTP ${res.status}.`);
        }

        return parsed;
    }

    function renderDiscrepancyPreviewRows(rows) {
        const list = Array.isArray(rows) ? rows : [];
        if (discrepancyPreviewCount) {
            discrepancyPreviewCount.textContent = `${list.length} row${list.length === 1 ? '' : 's'}`;
        }

        if (!discrepancyPreviewTbody) return;

        if (list.length === 0) {
            discrepancyPreviewTbody.innerHTML = `
                <tr>
                    <td colspan="3" class="p-6 text-center text-emerald-700 font-medium bg-emerald-50/40">
                        All active master list items match scanned records — no discrepancies found.
                    </td>
                </tr>
            `;
            return;
        }

        discrepancyPreviewTbody.innerHTML = list.map((row) => {
            const code = String(row.code ?? '');
            const type = String(row.type ?? '');
            const detail = String(row.detail ?? '');

            let badgeClasses = 'bg-slate-100 text-slate-800 border border-slate-200';
            if (type === 'Missing') {
                badgeClasses = 'bg-rose-50 text-rose-800 border border-rose-200';
            } else if (type === 'Unexpected') {
                badgeClasses = 'bg-amber-50 text-amber-900 border border-amber-200';
            }

            return `
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3 font-mono font-bold text-slate-900 whitespace-nowrap">${escapeHtml(code)}</td>
                    <td class="p-3 whitespace-nowrap">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold ${badgeClasses}">
                            ${escapeHtml(type)}
                        </span>
                    </td>
                    <td class="p-3 text-slate-700">${escapeHtml(detail)}</td>
                </tr>
            `;
        }).join('');
    }

    function renderDiscrepancyHistory(entries = latestDiscrepancyHistory) {
        latestDiscrepancyHistory = Array.isArray(entries) ? entries : [];
        const selectedAction = getSelectedHistoryAction();

        const filtered = selectedAction === 'all'
            ? latestDiscrepancyHistory
            : latestDiscrepancyHistory.filter((item) => String(item.action ?? '').toLowerCase() === selectedAction);

        if (discrepancyHistoryCount) {
            discrepancyHistoryCount.textContent = `${filtered.length} record${filtered.length === 1 ? '' : 's'}`;
        }

        if (!discrepancyHistoryTbody) return;

        if (filtered.length === 0) {
            discrepancyHistoryTbody.innerHTML = `
                <tr>
                    <td colspan="3" class="p-6 text-center text-slate-500">
                        No matching sent reports or CSV exports recorded for this station.
                    </td>
                </tr>
            `;
            return;
        }

        discrepancyHistoryTbody.innerHTML = filtered.map((item) => {
            const when = String(item.recorded_at_label ?? '—');
            const action = String(item.action ?? '').toLowerCase();
            const recipient = String(item.recipient ?? '—');
            const initiatedBy = String(item.initiated_by ?? 'System');
            const counts = `${Number(item.missing_count ?? 0)} missing · ${Number(item.unexpected_count ?? 0)} unexpected · ${Number(item.filtered_invalid_count ?? 0)} omitted`;

            let badge = `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-teal-50 text-teal-800 border border-teal-200">${escapeHtml(action)}</span>`;
            if (action === 'csv_export') {
                badge = `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-slate-100 text-slate-800 border border-slate-300">CSV Export</span>`;
            } else if (action === 'phone') {
                badge = `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-amber-50 text-amber-900 border border-amber-200">Phone SMS</span>`;
            } else if (action === 'email') {
                badge = `<span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold uppercase bg-emerald-50 text-emerald-800 border border-emerald-200">Email</span>`;
            }

            return `
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3 whitespace-nowrap text-slate-700">
                        <div class="font-semibold text-slate-900">${escapeHtml(when)}</div>
                        <div class="text-[11px] text-slate-500">by ${escapeHtml(initiatedBy)}</div>
                    </td>
                    <td class="p-3">
                        <div class="flex flex-wrap items-center gap-1.5">
                            ${badge}
                            <span class="font-mono text-slate-800">${escapeHtml(recipient)}</span>
                        </div>
                    </td>
                    <td class="p-3 text-slate-700 whitespace-nowrap font-medium">${escapeHtml(counts)}</td>
                </tr>
            `;
        }).join('');
    }

    async function loadDiscrepancyPreview(stationId) {
        if (!stationId) {
            showDiscrepancyAlert('Please select a station first.', 'danger');
            return;
        }

        if (previewDiscrepancyBtn) {
            previewDiscrepancyBtn.disabled = true;
            previewDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Loading...</span>';
        }

        try {
            const actionParam = encodeURIComponent(getSelectedHistoryAction());
            const data = await fetchAdminJson(stationId, `/preview?history_action=${actionParam}`, {
                method: 'GET',
            });

            latestDiscrepancyPreview = data;
            const stationLabel = data.station_identifier || `Station #${stationId}`;
            const missingItems = Array.isArray(data.missing_items) ? data.missing_items : [];
            const unexpectedItems = Array.isArray(data.unexpected_items) ? data.unexpected_items : [];
            const filteredInvalid = Array.isArray(data.filtered_invalid_scans) ? data.filtered_invalid_scans : [];
            const totalScanned = Number(data.total_scanned ?? 0);

            if (discrepancyMetaBadge) {
                discrepancyMetaBadge.textContent = `${stationLabel} · ${totalScanned} scans · ${missingItems.length} missing · ${unexpectedItems.length} unexpected`;
            }

            if (discrepancyRecipientInput && !discrepancyRecipientInput.value.trim() && data.recipient) {
                discrepancyRecipientInput.value = data.recipient;
            }

            if (discMissingList) {
                discMissingList.textContent = missingItems.length ? missingItems.join(', ') : 'None';
            }
            if (discUnexpectedList) {
                discUnexpectedList.textContent = unexpectedItems.length ? unexpectedItems.join(', ') : 'None';
            }
            if (discFilteredList) {
                discFilteredList.textContent = filteredInvalid.length
                    ? `${filteredInvalid.join(', ')} (${filteredInvalid.length} omitted)`
                    : 'None (0 omitted)';
            }
            discrepancySummaryBox?.classList.remove('hidden');

            renderDiscrepancyPreviewRows(data.discrepancies || []);
            renderDiscrepancyHistory(data.history || []);

            if (sendDiscrepancyBtn) sendDiscrepancyBtn.disabled = false;
            if (exportDiscrepancyCsvBtn) exportDiscrepancyCsvBtn.disabled = false;
        } catch (err) {
            if (sendDiscrepancyBtn) sendDiscrepancyBtn.disabled = true;
            if (exportDiscrepancyCsvBtn) exportDiscrepancyCsvBtn.disabled = true;
            showDiscrepancyAlert(err.message || 'Error loading discrepancy preview.', 'danger');
        } finally {
            if (previewDiscrepancyBtn) {
                previewDiscrepancyBtn.disabled = false;
                previewDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-eye"></i> <span>Preview</span>';
            }
        }
    }

    discrepancyStationSelect?.addEventListener('change', (e) => {
        const selectedOption = e.target.options[e.target.selectedIndex];
        const stationEmail = selectedOption?.getAttribute('data-email') || '';
        if (discrepancyRecipientInput) {
            discrepancyRecipientInput.value = stationEmail;
        }
        loadDiscrepancyPreview(e.target.value);
    });

    previewDiscrepancyBtn?.addEventListener('click', () => {
        loadDiscrepancyPreview(discrepancyStationSelect?.value);
    });

    discrepancyHistoryActionFilter?.addEventListener('change', () => {
        if (discrepancyStationSelect?.value) {
            loadDiscrepancyPreview(discrepancyStationSelect.value);
        } else {
            renderDiscrepancyHistory(latestDiscrepancyHistory);
        }
    });

    sendDiscrepancyBtn?.addEventListener('click', async () => {
        const stationId = discrepancyStationSelect?.value;
        if (!stationId) {
            showDiscrepancyAlert('Please select a station before sending a discrepancy report.', 'danger');
            return;
        }

        sendDiscrepancyBtn.disabled = true;
        sendDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Sending...</span>';

        try {
            const payload = await fetchAdminJson(stationId, '/send', {
                method: 'POST',
                body: JSON.stringify({
                    recipient: discrepancyRecipientInput?.value.trim() || null,
                    missing_items: (latestDiscrepancyPreview?.missing_items || []).map((code) => String(code)),
                    unexpected_items: (latestDiscrepancyPreview?.unexpected_items || []).map((code) => String(code)),
                    filtered_invalid_scans: (latestDiscrepancyPreview?.filtered_invalid_scans || []).map((code) => String(code)),
                    discrepancies: latestDiscrepancyPreview?.discrepancies || [],
                    history_action: getSelectedHistoryAction(),
                }),
            });

            if (Array.isArray(payload.history)) {
                renderDiscrepancyHistory(payload.history);
            }

            showDiscrepancyAlert(payload.message || 'Discrepancy report sent successfully.', 'success');
        } catch (err) {
            showDiscrepancyAlert(err.message || 'Error sending discrepancy report.', 'danger');
        } finally {
            sendDiscrepancyBtn.disabled = false;
            sendDiscrepancyBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> <span>Send Report</span>';
        }
    });

    exportDiscrepancyCsvBtn?.addEventListener('click', async () => {
        const stationId = discrepancyStationSelect?.value;
        if (!stationId) {
            showDiscrepancyAlert('Please select a station before downloading the CSV report.', 'danger');
            return;
        }

        exportDiscrepancyCsvBtn.disabled = true;
        exportDiscrepancyCsvBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Exporting...</span>';

        try {
            const params = new URLSearchParams();
            if (latestDiscrepancyPreview) {
                (latestDiscrepancyPreview.missing_items || []).forEach((code) => params.append('missing_items[]', String(code)));
                (latestDiscrepancyPreview.unexpected_items || []).forEach((code) => params.append('unexpected_items[]', String(code)));
                (latestDiscrepancyPreview.filtered_invalid_scans || []).forEach((code) => params.append('filtered_invalid_scans[]', String(code)));
            }

            const queryString = params.toString();
            const bases = resolvedAdminBase ? [resolvedAdminBase] : ['/api/admin', '/admin'];
            let downloaded = false;
            let lastErr = null;

            for (const base of bases) {
                const url = `${base}/stations/${encodeURIComponent(stationId)}/discrepancy-report/export.csv${queryString ? `?${queryString}` : ''}`;
                const res = await fetch(url, {
                    method: 'GET',
                    headers: getCsrfHeaders('text/csv, application/json'),
                    credentials: 'same-origin',
                });

                const contentType = (res.headers.get('content-type') || '').toLowerCase();
                if (!res.ok || contentType.includes('text/html')) {
                    const text = await res.text().catch(() => '');
                    lastErr = new Error(contentType.includes('text/html')
                        ? `CSV route ${url} returned HTML instead of CSV.`
                        : `CSV export failed (HTTP ${res.status}): ${text.slice(0, 120)}`);
                    continue;
                }

                const disposition = res.headers.get('Content-Disposition') || '';
                const match = disposition.match(/filename="?([^";]+)"?/i);
                const filename = match?.[1] || `discrepancy_report_station_${stationId}.csv`;

                const blob = await res.blob();
                const downloadUrl = window.URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = downloadUrl;
                link.download = filename;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.URL.revokeObjectURL(downloadUrl);

                resolvedAdminBase = base;
                downloaded = true;
                await loadDiscrepancyPreview(stationId);
                showDiscrepancyAlert(`Discrepancy CSV downloaded (${filename}).`, 'success');
                break;
            }

            if (!downloaded) {
                throw lastErr || new Error('Unable to download discrepancy CSV.');
            }
        } catch (err) {
            showDiscrepancyAlert(err.message || 'Unable to download discrepancy CSV.', 'danger');
        } finally {
            exportDiscrepancyCsvBtn.disabled = false;
            exportDiscrepancyCsvBtn.innerHTML = '<i class="fa-solid fa-file-csv"></i> <span>CSV</span>';
        }
    });

    // --- ADMIN MANIFEST NOTES HANDLER ---
    const adminNoteStation = document.getElementById('adminNoteStation');
    const adminNoteCode = document.getElementById('adminNoteCode');
    const adminNoteText = document.getElementById('adminNoteText');
    const saveAdminNoteBtn = document.getElementById('saveAdminNoteBtn');
    const adminNoteAlert = document.getElementById('adminNoteAlert');

    function showAdminNoteAlert(message, type = 'success') {
        if (!adminNoteAlert) return;
        adminNoteAlert.className = type === 'success'
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        adminNoteAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${escapeHtml(message)}</span>`;
        adminNoteAlert.classList.remove('hidden');
        setTimeout(() => adminNoteAlert.classList.add('hidden'), 4000);
    }

    saveAdminNoteBtn?.addEventListener('click', async () => {
        const stationId = adminNoteStation?.value;
        const trackingCode = adminNoteCode?.value.trim().toUpperCase() || '';
        const noteText = adminNoteText?.value.trim() || '';

        if (!stationId) {
            showAdminNoteAlert('Please select a station.', 'danger');
            return;
        }
        if (!trackingCode) {
            showAdminNoteAlert('Please enter a tracking code.', 'danger');
            return;
        }

        saveAdminNoteBtn.disabled = true;
        saveAdminNoteBtn.textContent = 'Saving Note...';

        try {
            const res = await fetch(`/api/admin/stations/${encodeURIComponent(stationId)}/notes`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    ...getCsrfHeaders('application/json'),
                },
                body: JSON.stringify({ code: trackingCode, note: noteText }),
            });

            if (res.ok) {
                showAdminNoteAlert(`Note successfully attached to ${trackingCode}!`, 'success');
                if (adminNoteCode) adminNoteCode.value = '';
                if (adminNoteText) adminNoteText.value = '';
            } else {
                throw new Error('Failed to save note');
            }
        } catch (e) {
            showAdminNoteAlert('Network or server error while saving note.', 'danger');
        } finally {
            saveAdminNoteBtn.disabled = false;
            saveAdminNoteBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save Note</span>';
        }
    });

    // --- MASTER LIST REAL-TIME MANAGEMENT & AJAX UPLOAD ---
    const stationSelect = document.getElementById('masterStationSelect');
    const formStationId = document.getElementById('formStationId');
    const masterUploadForm = document.getElementById('masterUploadForm');
    const masterUploadFile = document.getElementById('masterUploadFile');
    const masterUploadSubmitBtn = document.getElementById('masterUploadSubmitBtn');
    const masterTableBody = document.getElementById('masterTableBody');
    const masterCount = document.getElementById('masterCount');
    const clearMasterBtn = document.getElementById('clearMasterBtn');
    const masterListAlert = document.getElementById('masterListAlert');

    function showMasterAlert(message, type = 'success') {
        if (!masterListAlert) return;
        masterListAlert.className = type === 'success'
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        masterListAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${escapeHtml(message)}</span>`;
        masterListAlert.classList.remove('hidden');
        setTimeout(() => masterListAlert.classList.add('hidden'), 5000);
    }

    async function fetchMasterListDetails(stationId) {
        if (!stationId) return;
        if (formStationId) formStationId.value = stationId;
        if (clearMasterBtn) clearMasterBtn.disabled = false;

        try {
            const res = await fetch(`/api/admin/stations/${encodeURIComponent(stationId)}/master-list/items`, {
                credentials: 'same-origin',
                headers: getCsrfHeaders('application/json'),
            });
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }

            const data = await res.json();
            const items = Array.isArray(data.master_list) ? data.master_list : [];
            if (masterCount) masterCount.textContent = String(items.length);

            if (!masterTableBody) return;

            if (items.length === 0) {
                masterTableBody.innerHTML = `<tr><td colspan="5" class="p-6 text-center text-slate-500">No master list items found. Station is currently blank.</td></tr>`;
                return;
            }

            masterTableBody.innerHTML = items.map((m, idx) => `
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3 text-slate-600">${idx + 1}</td>
                    <td class="p-3 font-mono font-bold text-slate-900">${escapeHtml(m.tracking_number)}</td>
                    <td class="p-3 text-slate-700">${escapeHtml(m.hub || 'KE-3PL-Flexcom')}</td>
                    <td class="p-3 text-slate-700">${Number(m.aging || 0)} Days</td>
                    <td class="p-3 text-slate-500">${escapeHtml(formatArrivalDate(m.arrival_date))}</td>
                </tr>
            `).join('');
        } catch (e) {
            showMasterAlert('Failed to fetch real-time master list.', 'danger');
        }
    }

    stationSelect?.addEventListener('change', (e) => {
        fetchMasterListDetails(e.target.value);
    });

    masterUploadForm?.addEventListener('submit', async (e) => {
        e.preventDefault();

        const stationId = stationSelect?.value
            || formStationId?.value
            || stationSelect?.options[1]?.value
            || '';

        if (formStationId && stationId) {
            formStationId.value = stationId;
        }

        const file = masterUploadFile?.files?.[0] || null;
        if (!file) {
            showMasterAlert('Please choose a file to upload.', 'danger');
            return;
        }

        const originalBtnHtml = masterUploadSubmitBtn?.innerHTML || '';
        if (masterUploadSubmitBtn) {
            masterUploadSubmitBtn.disabled = true;
            masterUploadSubmitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> <span>Importing...</span>';
        }

        try {
            const formData = new FormData();
            if (stationId) {
                formData.set('station_id', stationId);
            }
            formData.set('file', file, file.name);

            const res = await fetch(masterUploadForm.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: getCsrfHeaders('application/json'),
                body: formData,
            });

            const contentType = (res.headers.get('content-type') || '').toLowerCase();
            const rawText = await res.text();
            const data = contentType.includes('application/json') && rawText
                ? JSON.parse(rawText)
                : {};

            if (!res.ok) {
                const validationMsg = data?.errors?.file?.[0] || data?.errors?.station_id?.[0];
                throw new Error(validationMsg || data?.message || `Upload failed (HTTP ${res.status}).`);
            }

            const effectiveStationId = String(data.station_id || stationId || '');
            showMasterAlert(data.message || 'Master list imported successfully.', 'success');
            masterUploadForm.reset();
            if (effectiveStationId) {
                if (stationSelect) stationSelect.value = effectiveStationId;
                if (formStationId) formStationId.value = effectiveStationId;
                await fetchMasterListDetails(effectiveStationId);

                if (discrepancyStationSelect?.value === effectiveStationId) {
                    await loadDiscrepancyPreview(effectiveStationId);
                }
            }
        } catch (err) {
            showMasterAlert(err.message || 'Error uploading master list.', 'danger');
        } finally {
            if (masterUploadSubmitBtn) {
                masterUploadSubmitBtn.disabled = false;
                masterUploadSubmitBtn.innerHTML = originalBtnHtml;
            }
        }
    });

    clearMasterBtn?.addEventListener('click', async () => {
        const stationId = stationSelect?.value;
        if (!stationId) return;
        if (!confirm('Clear and reset this station master list to blank?')) {
            return;
        }

        clearMasterBtn.disabled = true;
        clearMasterBtn.textContent = 'Clearing & Resetting...';

        try {
            const res = await fetch(`/api/admin/stations/${encodeURIComponent(stationId)}/master-list/clear`, {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    ...getCsrfHeaders('application/json'),
                },
            });

            if (res.ok) {
                showMasterAlert('Master list successfully cleared and reset to blank.', 'success');
                await fetchMasterListDetails(stationId);
                if (discrepancyStationSelect?.value === String(stationId)) {
                    await loadDiscrepancyPreview(stationId);
                }
            } else {
                throw new Error('Failed to reset');
            }
        } catch (e) {
            showMasterAlert('Error clearing master list.', 'danger');
        } finally {
            clearMasterBtn.disabled = false;
            clearMasterBtn.innerHTML = '<i class="fa-solid fa-trash-can"></i> <span>Clear / Reset Master List (Blank)</span>';
        }
    });

    // --- SECURITY ACCESS CONTROLS ---
    const securityStationSelect = document.getElementById('securityStationSelect');
    const selectAllCheckbox = document.getElementById('selectAllStations');
    const disableManualToggle = document.getElementById('disableManualToggle');
    const saveSecurityBtn = document.getElementById('saveSecurityBtn');
    const securityAlert = document.getElementById('securityAlert');

    function showSecurityAlert(message, type = 'success') {
        if (!securityAlert) return;
        securityAlert.className = type === 'success'
            ? 'rounded-xl p-3 text-xs mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 flex items-center gap-2'
            : 'rounded-xl p-3 text-xs mb-4 bg-red-50 border border-red-200 text-red-800 flex items-center gap-2';
        securityAlert.innerHTML = `<i class="fa-solid fa-circle-${type === 'success' ? 'check' : 'exclamation'} text-sm"></i> <span>${escapeHtml(message)}</span>`;
        securityAlert.classList.remove('hidden');
        setTimeout(() => securityAlert.classList.add('hidden'), 4000);
    }

    selectAllCheckbox?.addEventListener('change', (e) => {
        if (!securityStationSelect) return;
        const isChecked = e.target.checked;
        Array.from(securityStationSelect.options).forEach((opt) => {
            opt.selected = isChecked;
        });
    });

    saveSecurityBtn?.addEventListener('click', async () => {
        const selectedOptions = securityStationSelect ? Array.from(securityStationSelect.selectedOptions) : [];
        const stationIds = (selectAllCheckbox?.checked || selectedOptions.length === 0)
            ? 'all'
            : selectedOptions.map((opt) => opt.value);
        const isChecked = Boolean(disableManualToggle?.checked);
        saveSecurityBtn.disabled = true;
        saveSecurityBtn.textContent = 'Applying & Broadcasting...';

        try {
            const res = await fetch('/api/admin/stations/settings', {
                method: 'PUT',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    ...getCsrfHeaders('application/json'),
                },
                body: JSON.stringify({ station_ids: stationIds, disable_manual: isChecked }),
            });

            if (res.ok) {
                const data = await res.json();
                showSecurityAlert(data.message || 'Security settings successfully applied and broadcasted!', 'success');
            } else {
                throw new Error('Server response error');
            }
        } catch (e) {
            showSecurityAlert('Failed to save security configuration to server.', 'danger');
        } finally {
            saveSecurityBtn.disabled = false;
            saveSecurityBtn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> <span>Save & Broadcast Security Changes</span>';
        }
    });
});
</script>
@endsection