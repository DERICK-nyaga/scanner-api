@extends('layouts.app')

@section('title', 'PickUp Hub | Delivery Notes & Waybills')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div>
            <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Documentation</span>
            <h1 class="text-2xl font-bold text-slate-900 mt-1 flex items-center gap-2">
                <i class="fa-solid fa-file-lines text-blue-600"></i> Station Delivery Notes & Waybills
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Upload, archive, and review physical receipts, signed waybills, and proofs of dispatch for station packages.</p>
        </div>
        <div>
            <a href="{{ route('dashboard.index') }}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-3.5 py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- UPLOAD FORM CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-8">
        <h3 class="text-base font-bold text-slate-900 mb-1 flex items-center gap-2">
            <i class="fa-solid fa-cloud-arrow-up text-hub-600"></i> Upload New Delivery Note / Waybill
        </h3>
        <p class="text-xs text-slate-500 mb-6">Accepted formats include PDF scans, PNG, JPG, or JPEG up to 5MB.</p>

        <form action="{{ route('operations.delivery-notes.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                
                <!-- Station Selection -->
                <div class="md:col-span-3">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station</label>
                    <select name="station_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white" required @disabled($assignedStationId !== null)>
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}" @selected($assignedStationId === (int) $station->id)>{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                    @if($assignedStationId !== null)<input type="hidden" name="station_id" value="{{ $assignedStationId }}">@endif
                </div>

                <!-- Type Selection (Forward / Reverse) -->
                <div class="md:col-span-3">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Note Type</label>
                    <select name="type" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-xs focus:ring-2 focus:ring-hub-500 bg-white" required>
                        <option value="forward" selected>Forward</option>
                        <option value="reverse">Reverse</option>
                    </select>
                </div>

                <!-- File Input -->
                <div class="md:col-span-4">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Upload Delivery Note / Waybill</label>
                    <input type="file" name="delivery_note" class="block w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-hub-50 file:text-hub-700 hover:file:bg-hub-100 cursor-pointer border border-slate-300 rounded-lg bg-white" accept=".pdf,.jpg,.png,.jpeg" required>
                </div>

                <!-- Submit Button -->
                <div class="md:col-span-2">
                    <button type="submit" class="w-full bg-hub-600 hover:bg-hub-700 text-white font-medium py-2.5 px-4 rounded-lg text-xs shadow-sm transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-upload"></i>
                        <span>Upload</span>
                    </button>
                </div>

            </div>
        </form>
    </div>

    <!-- DELIVERY NOTES TABLE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-folder-open text-slate-700"></i> Uploaded Documents Archive
            </h3>
            <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider">
                {{ count($deliveryNotes) }} Total Files
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider border-b border-slate-200">
                    <tr>
                        <th class="p-4">Station</th>
                        <th class="p-4">Type</th>
                        <th class="p-4">File Name</th>
                        <th class="p-4">Uploaded At</th>
                        <th class="p-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    @forelse($deliveryNotes as $note)
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-4 font-semibold text-slate-900">{{ $note->station->unique_identifier ?? 'N/A' }}</td>
                        <td class="p-4">
                            @if($note->type === 'forward')
                                <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">Forward</span>
                            @else
                                <span class="bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">Reverse</span>
                            @endif
                        </td>
                        <td class="p-4 flex items-center gap-2 text-slate-800">
                            <i class="fa-solid fa-file-pdf text-red-500 text-base"></i>
                            <span class="font-medium">{{ $note->original_filename }}</span>
                        </td>
                        <td class="p-4 text-slate-400">{{ $note->created_at }}</td>
                        <td class="p-4 text-right">
                            <a href="{{ Storage::url($note->file_path) }}" target="_blank" class="bg-hub-50 hover:bg-hub-600 text-hub-700 hover:text-white font-medium py-1.5 px-3 rounded-lg border border-hub-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-eye text-[10px]"></i>
                                <span>View Document</span>
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="p-12 text-center text-slate-400 italic">
                            No delivery notes uploaded yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
