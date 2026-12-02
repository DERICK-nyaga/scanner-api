@extends('layouts.app')

@section('title', 'PickUp Hub | Reverse Logistics & Returns')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span class="bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Reverse Logistics</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-rotate-left text-rose-600"></i> Jumia Returned Packages & OTP Handover
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Track packages returning to the network, monitor pickup agent credentials, and verify acknowledgment PINs.</p>
        </div>
        <div>
            <a href="{{ route('dashboard.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- MAIN DATA TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-boxes-packing text-indigo-600"></i> Active Return Queue
            </h3>
            <span class="bg-rose-50 text-rose-700 text-xs font-semibold px-2.5 py-1 rounded-full border border-rose-200">
                {{ $returns->count() }} Total Returns
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4">Tracking #</th>
                        <th class="p-4">Return Date (EAT)</th>
                        <th class="p-4">Reason</th>
                        <th class="p-4">Status</th>
                        <th class="p-4">Agent Pickup Details</th>
                        <th class="p-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($returns as $ret)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-4 font-mono font-bold text-slate-900">{{ $ret->tracking_number }}</td>
                        <td class="p-4 text-slate-500 font-mono">
                            @if($ret->return_date)
                                {{ \Carbon\Carbon::parse($ret->return_date)->timezone('Africa/Nairobi')->format('Y-m-d H:i:s') }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="p-4 text-slate-600">{{ $ret->reason ?? '—' }}</td>
                        <td class="p-4">
                            <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-semibold px-2.5 py-1 rounded-full">
                                {{ $ret->status }}
                            </span>
                        </td>
                        <td class="p-4">
                            @if($ret->pickup)
                                <div class="font-medium text-slate-800">{{ $ret->pickup->agent_name }}</div>
                                <div class="text-[11px] text-slate-400 font-mono">{{ $ret->pickup->agent_phone }}</div>
                            @else
                                <span class="text-slate-400 italic">Pending Handover Assignment</span>
                            @endif
                        </td>
                        <td class="p-4 text-right">
                            <button type="button"
                                    data-return-id="{{ $ret->id }}"
                                    data-tracking="{{ $ret->tracking_number }}"
                                    class="verify-otp-btn bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white font-medium py-1.5 px-3 rounded-lg border border-emerald-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-key text-[10px]"></i>
                                <span>Verify OTP</span>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="p-12 text-center text-slate-400 italic">
                            No reverse packages logged in the system.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection