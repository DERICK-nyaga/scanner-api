@extends('layouts.app')

@section('title', 'PickUp Hub | Historical Scan Logs')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span style="background-color: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;" class="border text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Activity Logs</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-scroll" style="color: #2563eb;"></i> Historical Scan Logs & Retrieval
            </h1>
            <p class="text-xs text-slate-600 mt-0.5">Review past package scans, verification methods, match statuses, and timestamps across stations.</p>
        </div>
        <div>
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold px-3.5 py-2.5 rounded-lg border border-slate-200 transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- FILTER CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
        <form method="GET" action="{{ route('admin.scan.logs') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">

            <!-- Station Filter -->
            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Filter by Station</label>
                <select name="station_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white">
                    <option value="">All Stations</option>
                    @foreach($stations as $station)
                        <option value="{{ $station->id }}" {{ $stationId == $station->id ? 'selected' : '' }}>
                            {{ $station->unique_identifier }}
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Date Filter -->
            <div class="md:col-span-4">
                <label class="block text-xs font-semibold text-slate-800 uppercase tracking-wider mb-1.5">Filter by Date</label>
                <input type="date" name="date" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs text-slate-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white" value="{{ $date }}">
            </div>

            <!-- Actions -->
            <div class="md:col-span-4 flex items-center gap-2.5">
                <button type="submit" style="background-color: #2563eb; color: #ffffff;" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>Filter Logs</span>
                </button>
                <a href="{{ route('admin.scan.logs') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold py-2.5 px-4 rounded-lg border border-slate-200 text-xs transition flex items-center justify-center">
                    Reset
                </a>
            </div>

        </form>
    </div>

    <!-- SCAN LOGS TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-x-auto flex-1">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4 pl-6">Station</th>
                        <th class="p-4">Tracking Code</th>
                        <th class="p-4">Hub</th>
                        <th class="p-4">Aging</th>
                        <th class="p-4">Method</th>
                        <th class="p-4">Match Status</th>
                        <th class="p-4 pr-6 text-right">Scanned At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($scanLogs as $log)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="p-4 pl-6 font-bold text-slate-900">{{ $log->station->unique_identifier ?? 'N/A' }}</td>
                            <td class="p-4 font-mono font-bold text-blue-700">{{ $log->tracking_number ?? $log->code }}</td>
                            <td class="p-4 text-slate-700">{{ $log->hub }}</td>
                            <td class="p-4 text-slate-700">{{ $log->aging }} Days</td>
                            <td class="p-4">
                                @if(strtolower($log->method) == 'scanned')
                                    <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        {{ ucfirst($log->method) }}
                                    </span>
                                @else
                                    <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        {{ ucfirst($log->method) }}
                                    </span>
                                @endif
                            </td>
                            <td class="p-4">
                                @if(strtolower($log->match_status) == 'matched')
                                    <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        {{ ucfirst($log->match_status) }}
                                    </span>
                                @else
                                    <span class="bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        {{ ucfirst($log->match_status) }}
                                    </span>
                                @endif
                            </td>
                            <td class="p-4 pr-6 text-right text-slate-500 font-mono">{{ $log->scanned_at ?? $log->created_at }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-12 text-center text-slate-500 italic">
                                No historical scan logs found matching your criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination Footer -->
        <div class="bg-slate-50 px-6 py-4 border-t border-slate-200 flex flex-col sm:flex-row justify-between items-center gap-3">
            <div class="text-xs text-slate-600">
                Showing
                <span class="font-semibold text-slate-900">{{ $scanLogs->firstItem() ?? 0 }}</span>
                to
                <span class="font-semibold text-slate-900">{{ $scanLogs->lastItem() ?? 0 }}</span>
                of
                <span class="font-semibold text-slate-900">{{ $scanLogs->total() }}</span> entries
            </div>

            <div class="tailwind-pagination">
                {{ $scanLogs->withQueryString()->links() }}
            </div>
        </div>
    </div>

</div>
@endsection