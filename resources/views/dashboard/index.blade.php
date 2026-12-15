@extends('layouts.app')

@section('title', 'PickUp Hub | Operations Control Center')

@section('content')
<div class="min-h-screen bg-slate-50 dark:bg-slate-950 py-8 px-4 sm:px-6 lg:px-8">
    <div class="max-w-7xl mx-auto space-y-8">

        <!-- TOP HEADER & SESSION STATUS -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 sm:p-8 shadow-sm flex flex-col md:flex-row justify-between items-start md:items-center gap-6">
            <div>
                <div class="flex items-center gap-2.5">
                    <span class="bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">
                        Operations Hub
                    </span>
                    <span class="flex items-center gap-1.5 text-xs text-emerald-600 dark:text-emerald-400 font-medium">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        System Online
                    </span>
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-white mt-2 tracking-tight">
                    PickUp Hub Control Center
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                    Unified station workspace for inbound intake, reverse logistics, waybills, invoices, and real-time package scanning.
                </p>
            </div>

            <!-- Active Station Pill -->
            <div class="flex items-center gap-3 bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 px-4 py-3 rounded-2xl w-full md:w-auto justify-between md:justify-end">
                <div class="text-left md:text-right">
                    <p class="text-xs font-bold text-slate-900 dark:text-white">
                        Station Operator
                    </p>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 capitalize">
                        Role: <span class="font-semibold text-indigo-600 dark:text-indigo-400">Station Staff</span>
                    </p>
                </div>
            </div>
        </div>

        <!-- LIVE METRICS OVERVIEW -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Active Masterlist</span>
                    <span class="p-2 bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 rounded-lg text-sm">📋</span>
                </div>
                <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-3">{{ $masterlistCount ?? 0 }}</p>
                <p class="text-[11px] text-slate-500 mt-1">Packages awaiting collection</p>
            </div>

            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Inbound Today</span>
                    <span class="p-2 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 rounded-lg text-sm">📥</span>
                </div>
                <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-3">{{ $incomingCount ?? 0 }}</p>
                <p class="text-[11px] text-slate-500 mt-1">Logged into station inventory</p>
            </div>

            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pending Returns</span>
                    <span class="p-2 bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 rounded-lg text-sm">📦</span>
                </div>
                <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-3">{{ $returnsCount ?? 0 }}</p>
                <p class="text-[11px] text-slate-500 mt-1">Queued for linehaul pickup</p>
            </div>

            <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">OTP Handovers</span>
                    <span class="p-2 bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400 rounded-lg text-sm">🔐</span>
                </div>
                <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-3">{{ $otpCount ?? 0 }}</p>
                <p class="text-[11px] text-slate-500 mt-1">Verified return dispatches</p>
            </div>
        </div>

        <!-- PRIMARY OPERATIONS (FORWARD & REVERSE LOGISTICS) -->
        <div>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-4 px-1">
                Core Station Operations
            </h2>
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-5">

                <!-- 1. Incoming Packages Intake -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-sm hover:border-indigo-400 dark:hover:border-indigo-600 transition flex flex-col justify-between">
                    <div>
                        <div class="w-11 h-11 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center text-xl mb-4">
                            📥
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Incoming Packages Intake</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Batch-scan arriving linehaul parcels via live camera or manual barcode entry to register station inventory.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2">
                        <a href="{{ route('operations.incoming.create') }}" class="flex-1 text-center py-2.5 px-3 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold rounded-xl transition">
                            + Scan Incoming
                        </a>
                        <a href="{{ route('operations.incoming.index') }}" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold rounded-xl transition">
                            Archive
                        </a>
                    </div>
                </div>

                <!-- 2. Reverse Logistics & Return Dispatch -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-sm hover:border-indigo-400 dark:hover:border-indigo-600 transition flex flex-col justify-between">
                    <div>
                        <div class="w-11 h-11 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center text-xl mb-4">
                            📦
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Reverse Logistics & Returns</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Scan failed-delivery or customer return parcels, assign linehaul couriers, and trigger OTP handover verification.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2">
                        <a href="{{ route('operations.returns.create') }}" class="flex-1 text-center py-2.5 px-3 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold rounded-xl transition">
                            + Batch Returns
                        </a>
                        <a href="{{ route('operations.returns.index') }}" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold rounded-xl transition">
                            Returns List
                        </a>
                    </div>
                </div>

                <!-- 3. Delivery Notes & Waybills -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-sm hover:border-indigo-400 dark:hover:border-indigo-600 transition flex flex-col justify-between">
                    <div>
                        <div class="w-11 h-11 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center text-xl mb-4">
                            📄
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Delivery Notes & Waybills</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Upload, categorize (Forward / Reverse), and archive signed physical waybills and dispatch proofs.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2">
                        <a href="{{ route('operations.delivery-notes.index') }}" class="w-full text-center py-2.5 px-3 bg-blue-600 hover:bg-blue-500 text-white text-xs font-semibold rounded-xl transition">
                            Manage Waybills &rarr;
                        </a>
                    </div>
                </div>

                <!-- 4. Station Invoices -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 shadow-sm hover:border-indigo-400 dark:hover:border-indigo-600 transition flex flex-col justify-between">
                    <div>
                        <div class="w-11 h-11 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 flex items-center justify-center text-xl mb-4">
                            🧾
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Station Invoices</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                            Upload invoice PDFs/images, review extracted billing details, and track payment verification statuses.
                        </p>
                    </div>
                    <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2">
                        <a href="{{ route('invoice.upload') }}" class="flex-1 text-center py-2.5 px-3 bg-purple-600 hover:bg-purple-500 text-white text-xs font-semibold rounded-xl transition">
                            + Upload Invoice
                        </a>
                        <a href="#dashboardInvoicesSection" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold rounded-xl transition">
                            History
                        </a>
                    </div>
                </div>

            </div>
        </div>

        <!-- RECENT STATION INVOICES (DIRECT DASHBOARD ACCESS) -->
        <div id="dashboardInvoicesSection" class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 sm:p-8 shadow-sm">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                <div>
                    <div class="flex items-center gap-2">
                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white">
                            🧾 Station Invoices &amp; Payment Status
                        </h2>
                        <span id="dashboardInvoicesCountBadge" class="bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800 text-[10px] font-bold px-2.5 py-0.5 rounded-full">
                            Loading...
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Quick access to your station's submitted invoices, extracted amounts, and payment statuses.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" id="refreshDashboardInvoicesBtn" class="px-3.5 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-semibold rounded-xl transition">
                        Refresh
                    </button>
                    <a href="{{ route('invoice.upload') }}" class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white text-xs font-semibold rounded-xl shadow-sm transition">
                        + Upload / Manage Invoices &rarr;
                    </a>
                </div>
            </div>

            <div class="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto max-h-[320px]">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/80 text-slate-600 dark:text-slate-300 font-bold uppercase tracking-wider border-b border-slate-200 dark:border-slate-700 sticky top-0">
                            <tr>
                                <th class="p-3.5 pl-5">Invoice / Ref</th>
                                <th class="p-3.5">Station</th>
                                <th class="p-3.5">Amount</th>
                                <th class="p-3.5">Status</th>
                                <th class="p-3.5">Submitted</th>
                                <th class="p-3.5 pr-5 text-right">File</th>
                            </tr>
                        </thead>
                        <tbody id="dashboardInvoicesTbody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                            <tr>
                                <td colspan="6" class="p-6 text-center text-slate-500">
                                    Loading station invoices...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- LIVE STATION INVENTORY SCANNER (MAIN APP.JS) -->
        <div>
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-4 px-1">
                Live Station Floor Scanner
            </h2>
            <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 rounded-3xl border border-indigo-500/30 p-6 sm:p-8 shadow-lg flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <div class="flex items-start sm:items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 text-indigo-300 flex items-center justify-center text-2xl flex-shrink-0">
                        📱
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="text-lg font-extrabold text-white">Station Package Reconciliation Scanner</h3>
                            <span class="bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wider">
                                PWA Live
                            </span>
                        </div>
                        <p class="text-xs sm:text-sm text-slate-300 mt-1 max-w-2xl">
                            Launch the main scanning interface to audit packages currently on station shelves against the active master list and sync logs in real time.
                        </p>
                    </div>
                </div>

                <a href="{{ route('app.main') }}" class="w-full md:w-auto text-center px-6 py-3.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs sm:text-sm font-bold rounded-2xl shadow-lg shadow-indigo-600/30 transition flex items-center justify-center gap-2 flex-shrink-0">
                    <span>Launch Station Scanner</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const tbody = document.getElementById('dashboardInvoicesTbody');
    const badge = document.getElementById('dashboardInvoicesCountBadge');
    const refreshBtn = document.getElementById('refreshDashboardInvoicesBtn');

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    async function loadDashboardInvoices() {
        if (refreshBtn) {
            refreshBtn.disabled = true;
            refreshBtn.textContent = 'Refreshing...';
        }

        try {
            const res = await fetch("{{ route('api.invoices.index') }}", {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }

            const payload = await res.json();
            const invoices = Array.isArray(payload)
                ? payload
                : (Array.isArray(payload.invoices) ? payload.invoices : (Array.isArray(payload.data) ? payload.data : []));

            if (badge) {
                badge.textContent = `${invoices.length} invoice${invoices.length === 1 ? '' : 's'}`;
            }

            if (!tbody) return;

            if (invoices.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="p-8 text-center text-slate-500">
                            No invoices uploaded yet. Click <strong>+ Upload / Manage Invoices</strong> to submit your first invoice.
                        </td>
                    </tr>
                `;
                return;
            }

            tbody.innerHTML = invoices.slice(0, 10).map((inv) => {
                const ref = inv.invoice_number || inv.reference || inv.title || `INV-#${inv.id}`;
                const stationLabel = inv.station?.unique_identifier || inv.station?.name || inv.station_name || 'Assigned Station';
                const amount = inv.amount !== null && inv.amount !== undefined && inv.amount !== ''
                    ? `${inv.currency || 'KES'} ${Number(inv.amount).toLocaleString()}`
                    : '—';
                const isPaid = Boolean(inv.is_paid) || String(inv.status || '').toLowerCase() === 'paid';
                const statusBadge = isPaid
                    ? `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">Paid</span>`
                    : `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">${escapeHtml(inv.status || 'Pending')}</span>`;
                const createdAt = inv.created_at ? String(inv.created_at).slice(0, 10) : '—';
                const hasFile = Boolean(inv.file_path || inv.has_file || inv.file_url);
                const fileCell = hasFile
                    ? `<a href="/api/invoices/${encodeURIComponent(inv.id)}/file" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 bg-purple-50 hover:bg-purple-100 text-purple-700 border border-purple-200 rounded-lg font-semibold transition">View File</a>`
                    : `<span class="text-slate-400">Text Only</span>`;

                return `
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition">
                        <td class="p-3.5 pl-5 font-mono font-bold text-slate-900 dark:text-white">${escapeHtml(ref)}</td>
                        <td class="p-3.5 text-slate-600 dark:text-slate-300">${escapeHtml(stationLabel)}</td>
                        <td class="p-3.5 font-semibold text-slate-900 dark:text-white">${escapeHtml(amount)}</td>
                        <td class="p-3.5">${statusBadge}</td>
                        <td class="p-3.5 text-slate-500 font-mono">${escapeHtml(createdAt)}</td>
                        <td class="p-3.5 pr-5 text-right">${fileCell}</td>
                    </tr>
                `;
            }).join('');
        } catch (err) {
            if (badge) badge.textContent = 'Unavailable';
            if (tbody) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="p-6 text-center text-slate-500">
                            Unable to load invoice list right now. <a href="{{ route('invoice.upload') }}" class="text-purple-600 font-semibold underline">Open Invoices Page</a>
                        </td>
                    </tr>
                `;
            }
        } finally {
            if (refreshBtn) {
                refreshBtn.disabled = false;
                refreshBtn.textContent = 'Refresh';
            }
        }
    }

    refreshBtn?.addEventListener('click', loadDashboardInvoices);
    loadDashboardInvoices();
});
</script>
@endsection