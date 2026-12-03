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
                    Unified station workspace for inbound intake, reverse logistics, waybills, and real-time package scanning.
                </p>
            </div>

            <!-- Active Station Pill (Auth-Free) -->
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
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">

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
@endsection
