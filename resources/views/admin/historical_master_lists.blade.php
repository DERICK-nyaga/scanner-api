@extends('layouts.app')

@section('title', 'PickUp Hub | Historical Master Lists')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span style="background-color: #eff6ff; color: #1d4ed8; border-color: #bfdbfe;" class="border text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Archives</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-clock-rotate-left" style="color: #2563eb;"></i> Historical Uploaded Master Lists
            </h1>
            <p class="text-xs text-slate-600 mt-0.5">Browse historical expected package inventories, tracking batches, and active status logs across stations.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('admin.scan.logs') }}" class="bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-xs font-semibold px-3.5 py-2.5 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-scroll"></i> View Scan Logs
            </a>
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-200 text-xs font-semibold px-3.5 py-2.5 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- FILTER CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6">
        <form method="GET" action="{{ route('admin.historical.master') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
            <div class="md:col-span-8">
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
            <div class="md:col-span-4 flex items-center gap-2.5">
                <button type="submit" style="background-color: #2563eb; color: #ffffff;" class="flex-1 bg-blue-600 hover:bg-blue-700 text-white font-semibold py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2 cursor-pointer">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <span>Filter Records</span>
                </button>
                <a href="{{ route('admin.historical.master') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold py-2.5 px-4 rounded-lg border border-slate-200 text-xs transition flex items-center justify-center">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- HISTORICAL MASTER LISTS TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col">
        <div class="overflow-x-auto flex-1">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4 pl-6">Station</th>
                        <th class="p-4">Tracking Number</th>
                        <th class="p-4">Hub</th>
                        <th class="p-4">Initial Aging</th>
                        <th class="p-4">Status</th>
                        <th class="p-4 pr-6 text-right">Uploaded / Created At</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($historicalMasterLists as $item)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="p-4 pl-6 font-bold text-slate-900">{{ $item->station->unique_identifier ?? 'N/A' }}</td>
                            <td class="p-4 font-mono font-bold text-blue-700">{{ $item->tracking_number }}</td>
                            <td class="p-4 text-slate-700">{{ $item->hub }}</td>
                            <td class="p-4 text-slate-700">{{ $item->aging }} Days</td>
                            <td class="p-4">
                                @if($item->is_active)
                                    <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        Active Batch
                                    </span>
                                @else
                                    <span class="bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                        Archived
                                    </span>
                                @endif
                            </td>
                            <td class="p-4 pr-6 text-right text-slate-500 font-mono">{{ $item->created_at }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-12 text-center text-slate-500 italic">
                                No master list archives found.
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
                <span class="font-semibold text-slate-900">{{ $historicalMasterLists->firstItem() ?? 0 }}</span>
                to
                <span class="font-semibold text-slate-900">{{ $historicalMasterLists->lastItem() ?? 0 }}</span>
                of
                <span class="font-semibold text-slate-900">{{ $historicalMasterLists->total() }}</span> entries
            </div>

            <div class="tailwind-pagination">
                {{ $historicalMasterLists->withQueryString()->onEachSide(1)->links() }}
            </div>
        </div>
    </div>
</div>
@endsection