@extends('layouts.app')

@section('title', 'PickUp Hub | Delivery Notes & Waybills')

@section('content')
<div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-8 space-y-5 sm:space-y-6">

    <!-- PAGE HEADER -->
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-4 sm:p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div class="w-full sm:w-auto">
            <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold px-2.5 py-1 rounded-md uppercase tracking-wider">Documentation</span>
            <h1 class="text-xl sm:text-2xl font-bold text-slate-900 mt-1.5 flex items-start sm:items-center gap-2">
                <i class="fa-solid fa-file-lines text-blue-600 mt-1 sm:mt-0 shrink-0"></i>
                <span>Station Delivery Notes & Waybills</span>
            </h1>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">Upload, archive, and review physical receipts, signed waybills, and proofs of dispatch for station packages.</p>
        </div>
        <div class="w-full sm:w-auto shrink-0">
            <a href="{{ route('dashboard.index') }}" class="w-full sm:w-auto justify-center bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium px-4 py-2.5 sm:py-2 rounded-lg transition flex items-center gap-2">
                <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </div>

    <!-- FLASH ALERTS -->
    @if(session('success'))
        <div class="flex items-center gap-2 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
            <i class="fa-solid fa-circle-check text-emerald-600 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="flex items-start gap-2 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium">
            <i class="fa-solid fa-circle-exclamation text-red-500 mt-0.5 shrink-0"></i>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- UPLOAD FORM CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 sm:p-8">
        <h3 class="text-base font-bold text-slate-900 mb-1 flex items-center gap-2">
            <i class="fa-solid fa-cloud-arrow-up text-hub-600 shrink-0"></i>
            <span>Upload New Delivery Note / Waybill</span>
        </h3>
        <p class="text-xs text-slate-500 mb-5 sm:mb-6">Accepted formats include PDF scans, PNG, JPG, or JPEG up to 5MB.</p>

        <form id="deliveryNoteForm" action="{{ route('operations.delivery-notes.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-12 gap-4 items-end">

                <!-- Station Selection -->
                <div class="sm:col-span-1 md:col-span-3">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Select Station</label>
                    <select name="station_id" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm sm:text-xs focus:ring-2 focus:ring-hub-500 bg-white" required @disabled($assignedStationId !== null)>
                        <option value="" disabled selected>Select station...</option>
                        @foreach($stations as $station)
                            <option value="{{ $station->id }}" @selected($assignedStationId === (int) $station->id)>{{ $station->unique_identifier }}</option>
                        @endforeach
                    </select>
                    @if($assignedStationId !== null)<input type="hidden" name="station_id" value="{{ $assignedStationId }}">@endif
                </div>

                <!-- Type Selection (Forward / Reverse) -->
                <div class="sm:col-span-1 md:col-span-3">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Note Type</label>
                    <select name="type" class="w-full px-3 py-2.5 border border-slate-300 rounded-lg text-sm sm:text-xs focus:ring-2 focus:ring-hub-500 bg-white" required>
                        <option value="forward" selected>Forward</option>
                        <option value="reverse">Reverse</option>
                    </select>
                </div>

                <!-- File Input -->
                <div class="sm:col-span-2 md:col-span-4">
                    <label class="block text-xs font-medium text-slate-700 uppercase tracking-wider mb-1.5">Upload Delivery Note / Waybill</label>
                    <input id="deliveryNoteInput" type="file" name="delivery_note" class="block w-full text-xs text-slate-500 file:mr-3 file:py-2.5 sm:file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-hub-50 file:text-hub-700 hover:file:bg-hub-100 cursor-pointer border border-slate-300 rounded-lg bg-white" accept=".pdf,.jpg,.png,.jpeg" required>
                </div>

                <!-- Submit Button -->
                <div class="sm:col-span-2 md:col-span-2 pt-1 sm:pt-0">
                    <button type="submit" class="w-full bg-hub-600 hover:bg-hub-700 text-white font-medium py-3 sm:py-2.5 px-4 rounded-lg text-sm sm:text-xs shadow-sm transition flex items-center justify-center gap-2">
                        <i class="fa-solid fa-upload"></i>
                        <span>Upload</span>
                    </button>
                </div>

            </div>

            <!-- File Size Error Alert -->
            <div id="fileErrorBox" class="hidden items-center gap-2 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-medium">
                <i class="fa-solid fa-circle-exclamation shrink-0"></i>
                <span id="fileErrorText">Selected file exceeds the 5MB limit.</span>
            </div>

            <!-- Live File Preview Box -->
            <div id="filePreviewBox" class="hidden items-center justify-between gap-3 p-3 rounded-xl bg-slate-50 border border-slate-200">
                <div class="flex items-center gap-3 min-w-0">
                    <img id="imagePreviewThumb" src="" alt="Waybill preview" class="hidden w-12 h-12 rounded-lg object-cover border border-slate-200 bg-white shrink-0">
                    <div id="pdfPreviewIcon" class="hidden w-12 h-12 rounded-lg bg-red-50 border border-red-100 items-center justify-center shrink-0">
                        <i class="fa-solid fa-file-pdf text-red-500 text-xl"></i>
                    </div>
                    <div class="min-w-0">
                        <p id="previewFileName" class="text-xs font-semibold text-slate-800 truncate"></p>
                        <p id="previewFileMeta" class="text-[11px] text-slate-500 mt-0.5"></p>
                    </div>
                </div>
                <button type="button" id="clearFileBtn" class="text-xs font-medium text-slate-500 hover:text-red-600 px-2.5 py-1.5 rounded-lg hover:bg-red-50 transition shrink-0">
                    Remove
                </button>
            </div>
        </form>
    </div>

    <!-- DELIVERY NOTES ARCHIVE CARD -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-wrap justify-between items-center gap-2">
            <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-folder-open text-slate-700"></i>
                <span>Uploaded Documents Archive</span>
            </h3>
            <span class="bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold px-2.5 py-1 rounded-full uppercase tracking-wider">
                {{ count($deliveryNotes) }} Total Files
            </span>
        </div>

        <!-- MOBILE CARD LIST (Visible below md breakpoint) -->
        <div class="divide-y divide-slate-100 md:hidden">
            @forelse($deliveryNotes as $note)
            @php
                $isPdf = \Illuminate\Support\Str::endsWith(strtolower((string) $note->original_filename), '.pdf');
                $cleanPath = ltrim((string) $note->file_path, '/');
                if (\Illuminate\Support\Str::startsWith($cleanPath, 'public/')) {
                    $cleanPath = \Illuminate\Support\Str::after($cleanPath, 'public/');
                }
                if (\Illuminate\Support\Str::startsWith($cleanPath, 'storage/')) {
                    $cleanPath = \Illuminate\Support\Str::after($cleanPath, 'storage/');
                }
                $disk = \Illuminate\Support\Facades\Storage::disk('public');
                $exists = $cleanPath !== '' && $disk->exists($cleanPath);
                $docUrl = $exists ? $disk->url($cleanPath) : null;
            @endphp
            <div class="p-4 space-y-3 hover:bg-slate-50 transition">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-sm text-slate-900">{{ $note->station->unique_identifier ?? 'N/A' }}</span>
                    @if($note->type === 'forward')
                        <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0">Forward</span>
                    @else
                        <span class="bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider shrink-0">Reverse</span>
                    @endif
                </div>

                <div class="flex items-start gap-2 text-xs text-slate-800 bg-slate-50 p-2.5 rounded-lg border border-slate-100">
                    @if($isPdf)
                        <i class="fa-solid fa-file-pdf text-red-500 text-base mt-0.5 shrink-0"></i>
                    @else
                        <i class="fa-solid fa-file-image text-blue-500 text-base mt-0.5 shrink-0"></i>
                    @endif
                    <span class="font-medium break-all leading-snug">{{ $note->original_filename }}</span>
                </div>

                <div class="flex items-center justify-between gap-2 pt-1 flex-wrap">
                    <span class="text-[11px] text-slate-400">
                        <i class="fa-regular fa-clock mr-1"></i>{{ $note->created_at }}
                    </span>
                    <div class="flex items-center gap-2 shrink-0">
                        @if($docUrl)
                            <a href="{{ $docUrl }}" target="_blank" rel="noopener noreferrer" class="bg-hub-50 hover:bg-hub-600 text-hub-700 hover:text-white font-medium py-2 px-3 rounded-lg border border-hub-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-eye text-[10px]"></i>
                                <span>View</span>
                            </a>
                        @else
                            <span class="text-[11px] text-red-500 font-medium">File missing</span>
                        @endif
                        <form action="{{ route('operations.delivery-notes.destroy', $note) }}" method="POST" class="inline" onsubmit="return confirm('Delete this delivery note permanently?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="bg-red-50 hover:bg-red-600 text-red-700 hover:text-white font-medium py-2 px-3 rounded-lg border border-red-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                <i class="fa-solid fa-trash-can text-[10px]"></i>
                                <span>Delete</span>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            @empty
            <div class="p-10 text-center text-xs text-slate-400 italic">
                No delivery notes uploaded yet.
            </div>
            @endforelse
        </div>

        <!-- DESKTOP TABLE (Visible on md and larger) -->
        <div class="hidden md:block overflow-x-auto">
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
                    @php
                        $isPdf = \Illuminate\Support\Str::endsWith(strtolower((string) $note->original_filename), '.pdf');
                        $cleanPath = ltrim((string) $note->file_path, '/');
                        if (\Illuminate\Support\Str::startsWith($cleanPath, 'public/')) {
                            $cleanPath = \Illuminate\Support\Str::after($cleanPath, 'public/');
                        }
                        if (\Illuminate\Support\Str::startsWith($cleanPath, 'storage/')) {
                            $cleanPath = \Illuminate\Support\Str::after($cleanPath, 'storage/');
                        }
                        $disk = \Illuminate\Support\Facades\Storage::disk('public');
                        $exists = $cleanPath !== '' && $disk->exists($cleanPath);
                        $docUrl = $exists ? $disk->url($cleanPath) : null;
                    @endphp
                    <tr class="hover:bg-slate-50 transition">
                        <td class="p-4 font-semibold text-slate-900 whitespace-nowrap">{{ $note->station->unique_identifier ?? 'N/A' }}</td>
                        <td class="p-4 whitespace-nowrap">
                            @if($note->type === 'forward')
                                <span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">Forward</span>
                            @else
                                <span class="bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">Reverse</span>
                            @endif
                        </td>
                        <td class="p-4 text-slate-800 max-w-xs">
                            <div class="flex items-center gap-2">
                                @if($isPdf)
                                    <i class="fa-solid fa-file-pdf text-red-500 text-base shrink-0"></i>
                                @else
                                    <i class="fa-solid fa-file-image text-blue-500 text-base shrink-0"></i>
                                @endif
                                <span class="font-medium truncate" title="{{ $note->original_filename }}">{{ $note->original_filename }}</span>
                            </div>
                        </td>
                        <td class="p-4 text-slate-400 whitespace-nowrap">{{ $note->created_at }}</td>
                        <td class="p-4 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-2">
                                @if($docUrl)
                                    <a href="{{ $docUrl }}" target="_blank" rel="noopener noreferrer" class="bg-hub-50 hover:bg-hub-600 text-hub-700 hover:text-white font-medium py-1.5 px-3 rounded-lg border border-hub-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                        <i class="fa-solid fa-eye text-[10px]"></i>
                                        <span>View Document</span>
                                    </a>
                                @else
                                    <span class="text-[11px] text-red-500 font-medium">File missing</span>
                                @endif
                                <form action="{{ route('operations.delivery-notes.destroy', $note) }}" method="POST" class="inline" onsubmit="return confirm('Delete this delivery note permanently?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="bg-red-50 hover:bg-red-600 text-red-700 hover:text-white font-medium py-1.5 px-3 rounded-lg border border-red-200 transition text-xs shadow-sm inline-flex items-center gap-1.5">
                                        <i class="fa-solid fa-trash-can text-[10px]"></i>
                                        <span>Delete</span>
                                    </button>
                                </form>
                            </div>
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const MAX_BYTES = 5 * 1024 * 1024; // 5MB
    const form = document.getElementById('deliveryNoteForm');
    const fileInput = document.getElementById('deliveryNoteInput');
    const errorBox = document.getElementById('fileErrorBox');
    const errorText = document.getElementById('fileErrorText');
    const previewBox = document.getElementById('filePreviewBox');
    const imageThumb = document.getElementById('imagePreviewThumb');
    const pdfIcon = document.getElementById('pdfPreviewIcon');
    const previewFileName = document.getElementById('previewFileName');
    const previewFileMeta = document.getElementById('previewFileMeta');
    const clearFileBtn = document.getElementById('clearFileBtn');

    let currentObjectUrl = null;

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function hideError() {
        errorBox.classList.add('hidden');
        errorBox.classList.remove('flex');
    }

    function showError(msg) {
        errorText.textContent = msg;
        errorBox.classList.remove('hidden');
        errorBox.classList.add('flex');
    }

    function resetPreview() {
        if (currentObjectUrl) {
            URL.revokeObjectURL(currentObjectUrl);
            currentObjectUrl = null;
        }
        imageThumb.src = '';
        imageThumb.classList.add('hidden');
        pdfIcon.classList.add('hidden');
        pdfIcon.classList.remove('flex');
        previewBox.classList.add('hidden');
        previewBox.classList.remove('flex');
    }

    function clearSelection() {
        fileInput.value = '';
        resetPreview();
    }

    fileInput.addEventListener('change', function () {
        hideError();
        resetPreview();

        const file = fileInput.files && fileInput.files[0];
        if (!file) return;

        if (file.size > MAX_BYTES) {
            clearSelection();
            showError(`"${file.name}" is ${formatBytes(file.size)}, which exceeds the 5MB upload limit.`);
            return;
        }

        const isImage = file.type.startsWith('image/') || /\.(jpe?g|png)$/i.test(file.name);
        previewFileName.textContent = file.name;
        previewFileMeta.textContent = `${formatBytes(file.size)} · Ready to upload`;

        if (isImage) {
            currentObjectUrl = URL.createObjectURL(file);
            imageThumb.src = currentObjectUrl;
            imageThumb.classList.remove('hidden');
        } else {
            pdfIcon.classList.remove('hidden');
            pdfIcon.classList.add('flex');
        }

        previewBox.classList.remove('hidden');
        previewBox.classList.add('flex');
    });

    clearFileBtn.addEventListener('click', function () {
        hideError();
        clearSelection();
    });

    form.addEventListener('submit', function (e) {
        const file = fileInput.files && fileInput.files[0];
        if (file && file.size > MAX_BYTES) {
            e.preventDefault();
            clearSelection();
            showError(`"${file.name}" exceeds the 5MB upload limit.`);
        }
    });
});
</script>
@endsection