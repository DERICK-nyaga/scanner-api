@extends('layouts.app')

@section('title', 'PickUp Hub | SMS Notification Logs')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Automated Comms</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-comments text-amber-600"></i> Customer SMS Notification Audit Log
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Track automated customer reminder messages, expiration alerts, and mobile delivery statuses.</p>
        </div>
        <div>
            <a href="{{ route('admin.dashboard') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- MAIN DATA TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-message text-slate-700"></i> SMS Transmission Archive
            </h3>
            <span class="bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider">
                {{ count($smsLogs) }} Total Messages
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4">Station</th>
                        <th class="p-4">Recipient Phone</th>
                        <th class="p-4">Message Content</th>
                        <th class="p-4">Status</th>
                        <th class="p-4 text-right">Timestamp</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($smsLogs as $sms)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-4 font-semibold text-slate-900">{{ $sms->station->unique_identifier ?? 'N/A' }}</td>
                        <td class="p-4 font-mono font-medium text-slate-800">{{ $sms->recipient_phone }}</td>
                        <td class="p-4 text-slate-600 max-w-md truncate" title="{{ $sms->message_content }}">
                            {{ $sms->message_content }}
                        </td>
                        <td class="p-4">
                            <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-semibold px-2.5 py-1 rounded-full uppercase tracking-wider">
                                {{ $sms->status }}
                            </span>
                        </td>
                        <td class="p-4 text-right text-slate-400">{{ $sms->created_at }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="p-12 text-center text-slate-400 italic">
                            No SMS reminders sent yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection