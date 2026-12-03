@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white dark:bg-slate-900 p-6 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-sm">
        <div>
            <span class="bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Inventory Archive</span>
            <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white mt-1 flex items-center gap-2">
                📥 Station Incoming Packages
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Review, filter, and track inbound deliveries and linehaul intake records.</p>
        </div>
        <div class="flex items-center gap-3">
            <a href="{{ route('operations.incoming.create') }}" class="bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold px-4 py-2.5 rounded-xl transition flex items-center gap-2 shadow-sm">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4z"/></svg>
                <span>New Inbound Intake</span>
            </a>
            <a href="{{ route('dashboard.index') }}" class="bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs font-medium px-3.5 py-2.5 rounded-xl transition flex items-center gap-2">
                &larr; Dashboard
            </a>
        </div>
    </div>

    <!-- SUCCESS MESSAGE -->
    @if(session('success'))
        <div class="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 rounded-2xl flex items-start gap-3 shadow-sm" role="alert">
            <svg class="w-5 h-5 text-emerald-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <div class="text-sm font-medium">{{ session('success') }}</div>
        </div>
    @endif

    <!-- FILTER & SEARCH BAR CARD -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-4 sm:p-6">
        <form method="GET" action="{{ route('operations.incoming.index') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            
            <!-- Station Filter -->
            <div class="md:col-span-4">
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">Filter by Station</label>
                <select name="station" class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500">
                    <option value="">All Stations</option>
                    @foreach($stations as $st)
                        <option value="{{ $st->name }}" {{ $stationFilter === $st->name ? 'selected' : '' }}>{{ $st->name }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Search Bar -->
            <div class="md:col-span-6">
                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">Search Tracking / Courier</label>
                <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Search by tracking number, courier name, or phone..." class="w-full px-4 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white placeholder-slate-400 focus:ring-2 focus:ring-indigo-500">
            </div>

            <!-- Filter Buttons -->
            <div class="md:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 dark:hover:bg-indigo-500 text-white font-medium py-2.5 px-4 rounded-xl text-xs transition shadow-sm">
                    Filter
                </button>
                <a href="{{ route('operations.incoming.index') }}" class="bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 font-medium py-2.5 px-3 rounded-xl text-xs transition flex items-center justify-center" title="Reset">
                    ↺
                </a>
            </div>

        </form>
    </div>

    <!-- INCOMING PACKAGES TABLE CARD -->
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center">
            <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                📦 Inbound Packages Archive
            </h3>
            <span class="bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-400 border border-indigo-200 dark:border-indigo-800 text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider">
                {{ $incomingPackages->total() }} Total Records
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-400 font-semibold uppercase tracking-wider border-b border-slate-200 dark:border-slate-800">
                    <tr>
                        <th class="p-4">Station</th>
                        <th class="p-4">Tracking Number</th>
                        <th class="p-4">Courier Partner</th>
                        <th class="p-4">Courier Phone</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Arrival Date</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                    @forelse($incomingPackages as $pkg)
                    <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/50 transition">
                        <td class="p-4 font-semibold text-slate-900 dark:text-white">{{ $pkg->station ?? 'General Hub' }}</td>
                        <td class="p-4 font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ $pkg->tracking_number }}</td>
                        <td class="p-4">{{ $pkg->linehaul_id }}</td>
                        <td class="p-4 text-slate-500 dark:text-slate-400">{{ $pkg->courier_phone }}</td>
                        <td class="p-4">
                            <span class="bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 text-[10px] font-bold px-2.5 py-0.5 rounded-md uppercase tracking-wider">
                                {{ $pkg->status }}
                            </span>
                        </td>
                        <td class="p-4 text-slate-400">{{ $pkg->arrival_date ? $pkg->arrival_date->format('Y-m-d H:i') : $pkg->created_at->format('Y-m-d H:i') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-12 text-center text-slate-400 italic">
                            No incoming packages found matching your criteria.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination Links -->
        @if($incomingPackages->hasPages())
            <div class="p-4 border-t border-slate-100 dark:border-slate-800">
                {{ $incomingPackages->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
