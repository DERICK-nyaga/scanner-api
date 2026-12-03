@extends('layouts.app')

@section('title', 'PickUp Hub | Operations Control Center')

@section('content')
<div class="min-h-[85vh] flex items-center justify-center py-6 sm:py-12 px-3 sm:px-6 lg:px-8 bg-gradient-to-br from-slate-900 via-zinc-900 to-indigo-950 overflow-x-hidden">
    <div class="w-full max-w-2xl mx-auto">
        
        <!-- Main Card -->
        <div class="bg-white/95 dark:bg-slate-900/90 backdrop-blur-xl shadow-2xl rounded-2xl sm:rounded-3xl p-4 sm:p-8 border border-white/20 transition-all duration-300 w-full box-border">
            
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-5 mb-5 border-b border-slate-100 dark:border-slate-800">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="text-2xl sm:text-3xl">📥</span> Batch Incoming Packages Intake
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">Scan arriving packages, record inbound courier, and log station inventory.</p>
                </div>
                <a href="{{ route('dashboard.index') }}" class="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs font-semibold text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-950/50 hover:bg-indigo-100 dark:hover:bg-indigo-900 rounded-full transition-all duration-200 shadow-sm self-start sm:self-auto">
                    &larr; Dashboard
                </a>
            </div>

            <!-- Success Message -->
            @if(session('success'))
                <div class="mb-5 p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 rounded-2xl flex items-start gap-3 shadow-sm text-xs sm:text-sm" role="alert">
                    <svg class="w-5 h-5 text-emerald-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <div class="font-medium">{{ session('success') }}</div>
                </div>
            @endif

            <!-- Validation Errors -->
            @if($errors->any())
                <div class="mb-5 p-4 bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-300 rounded-2xl shadow-sm" role="alert">
                    <div class="flex items-center gap-2 font-semibold text-xs mb-1">
                        <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        Please check inputs:
                    </div>
                    <ul class="list-disc list-inside text-xs space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <!-- Main Form (Submits Batch Array) -->
            <form action="{{ route('operations.incoming.store') }}" method="POST" class="space-y-5 w-full" id="batchIncomingForm">
                @csrf

                <!-- Metadata Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Station Selection -->
                    <div>
                        <label for="station" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Station <span class="text-slate-400 font-normal lowercase">(optional)</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500 focus:outline-none transition-all" name="station" id="station" @disabled(! $isPrivileged)>
                            @if($isPrivileged)<option value="" class="bg-white dark:bg-slate-900 text-slate-400">-- Select Hub Station --</option>@endif
                            @foreach($stations ?? [] as $st)
                                <option value="{{ $st->name }}" {{ (!$isPrivileged || old('station') == $st->name) ? 'selected' : '' }} class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2">
                                    {{ $st->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                            Logged in for station: <span class="font-semibold text-indigo-600 dark:text-indigo-400">{{ auth()->user()->name ?? auth()->user()->email }}</span>
                        </p>
                    </div>

                    <!-- Inbound Courier Selection -->
                    <div>
                        <label for="inbound_courier" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Inbound Courier <span class="text-rose-500">*</span>
                        </label>
                        <select class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500" 
                                id="inbound_courier" name="inbound_courier" required>
                            <option value="">-- Select Courier --</option>
                            @foreach(['G4S', 'Lakeland', 'Elegant', 'Kimcindy', 'BeeJohns'] as $courier)
                                <option value="{{ $courier }}" {{ old('inbound_courier') == $courier ? 'selected' : '' }}>{{ $courier }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Courier Phone Number & Linehaul ID Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="courier_phone" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Courier Driver / Manager Phone <span class="text-slate-400 font-normal lowercase">(for delivery acknowledgment)</span>
                        </label>
                        <input type="text" class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500" 
                               id="courier_phone" name="courier_phone" value="{{ old('courier_phone') }}" placeholder="e.g. +254712345678" required>
                    </div>

                    <div>
                        <label for="linehaul_id" class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Linehaul ID / Dispatch Reference <span class="text-rose-500">*</span>
                        </label>
                        <input type="text" class="w-full px-3 sm:px-4 py-2.5 sm:py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm focus:ring-2 focus:ring-indigo-500" 
                               id="linehaul_id" name="linehaul_id" value="{{ old('linehaul_id') }}" placeholder="e.g. LH-2026-001" required>
                    </div>
                </div>

                <!-- Camera Toggle Button -->
                <div>
                    <button type="button" id="toggleScannerBtn" onclick="toggleScanner()" 
                            class="w-full py-3 px-4 bg-gradient-to-r from-slate-900 to-indigo-900 hover:from-slate-800 hover:to-indigo-800 text-white font-semibold rounded-2xl shadow-lg transition-all flex items-center justify-center gap-3 text-xs sm:text-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-camera-fill text-indigo-300 shrink-0" viewBox="0 0 16 16">
                            <path d="M10.5 8.5a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0z"/>
                            <path d="M2 4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-1.72a2 2 0 0 1-1.414-.586l-.828-.828A2 2 0 0 0 9.172 2H6.828a2 2 0 0 0-1.414.586l-.828.828A2 2 0 0 1 3.172 4H2zm.5 2a.5.5 0 1 1 0-1 .5.5 0 0 1 0 1zm9 2.5a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0z"/>
                        </svg>
                        <span id="toggleBtnText">Open Live Camera Scanner for Incoming Intake</span>
                    </button>
                </div>

                <!-- Collapsible Camera Viewport -->
                <div id="scannerContainer" class="hidden p-3 sm:p-4 bg-slate-950 rounded-2xl shadow-inner border border-slate-800 text-white w-full box-border">
                    <div class="flex justify-between items-center mb-3">
                        <span class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-rose-400 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span> Continuous Viewport Scanning
                        </span>
                        <button type="button" onclick="toggleScanner()" class="px-2.5 py-1 text-xs text-slate-300 bg-slate-800 hover:bg-slate-700 rounded-lg">Close</button>
                    </div>
                    <div id="reader" style="width: 100%; height: 280px; position: relative;" class="rounded-xl overflow-hidden bg-black border border-slate-800"></div>
                    <div id="cameraErrorMsg" class="text-rose-400 text-xs mt-2 hidden"></div>
                    <div class="text-center text-slate-400 text-[11px] sm:text-xs mt-3">Scanned barcodes will append to the queue automatically.</div>
                </div>

                <!-- Manual Code Input Row -->
                <div class="flex flex-col sm:flex-row gap-2 w-full">
                    <input type="text" id="manual_code_input" onkeydown="if(event.key === 'Enter') { event.preventDefault(); addScannedCodeManually(); }" class="w-full sm:flex-1 px-4 py-3 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white placeholder-slate-400 text-xs sm:text-sm" placeholder="Type barcode and press Add or Enter...">
                    <button type="button" onclick="addScannedCodeManually()" class="w-full sm:w-auto px-5 py-3 bg-indigo-600 hover:bg-indigo-500 text-white font-semibold rounded-xl text-xs sm:text-sm transition shrink-0">Add to Queue</button>
                </div>

                <!-- Scanned Batch Queue Table/List -->
                <div class="border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden w-full">
                    <div class="bg-slate-50 dark:bg-slate-800/60 px-4 py-3 flex justify-between items-center border-b border-slate-200 dark:border-slate-800">
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">Incoming Packages Queue</span>
                        <span id="queueCountBadge" class="px-2.5 py-0.5 text-xs font-bold bg-indigo-100 dark:bg-indigo-950 text-indigo-600 dark:text-indigo-400 rounded-full">0 items</span>
                    </div>
                    <div id="batchQueueContainer" class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                        <div id="emptyQueueMsg" class="p-6 text-center text-xs sm:text-sm text-slate-400">No packages scanned yet. Use camera or manual entry above.</div>
                    </div>
                </div>

                <!-- Hidden inputs container injected dynamically via JS for form submission -->
                <div id="hiddenInputsContainer"></div>

                <!-- Final Submit Button -->
                <button type="submit" id="submitBatchBtn" class="w-full py-3.5 sm:py-4 px-4 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl shadow-lg shadow-emerald-600/20 transition flex items-center justify-center gap-2 text-xs sm:text-sm opacity-50 cursor-not-allowed" disabled>
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-send-check shrink-0" viewBox="0 0 16 16">
                        <path fill-rule="evenodd" d="M15.964.686a.5.5 0 0 0-.65-.65L.767 5.855H.766l-.452.18a.5.5 0 0 0-.082.887l.41.26.001.002 4.995 3.178 3.178 4.995.002.002.26.41a.5.5 0 0 0 .887-.082l5.17-14.546zm-1.214 1.15L6.5 10.15l-.653-.413L1.5 6.908l13.25-5.072z"/>
                    </svg>
                    <span>Confirm Inbound Intake & Save Batch Inventory</span>
                </button>
            </form>

        </div>
    </div>
</div>

<!-- Include HTML5-QRCode Scanner CDN -->
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
    let scannedPackages = [];
    let html5QrCode = null;
    let isScannerOpen = false;

    function toggleScanner() {
        const container = document.getElementById('scannerContainer');
        const btnText = document.getElementById('toggleBtnText');
        const errorMsgDiv = document.getElementById('cameraErrorMsg');
        isScannerOpen = !isScannerOpen;

        errorMsgDiv.classList.add('hidden');
        errorMsgDiv.textContent = '';

        if (isScannerOpen) {
            container.classList.remove('hidden');
            btnText.textContent = 'Close Camera Scanner';
            
            if (location.protocol !== 'https:' && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                errorMsgDiv.textContent = 'Warning: Mobile browsers require HTTPS to access the camera.';
                errorMsgDiv.classList.remove('hidden');
            }

            setTimeout(() => {
                if (!html5QrCode) {
                    html5QrCode = new Html5Qrcode("reader");
                }

                const config = { 
                    fps: 10, 
                    qrbox: { width: 250, height: 150 },
                    aspectRatio: 1.0 
                };
                
                html5QrCode.start(
                    { facingMode: "environment" }, 
                    config, 
                    onScanSuccess, 
                    onScanFailure
                ).catch(err => {
                    console.error("Camera error: ", err);
                    errorMsgDiv.textContent = "Camera error: " + (err.message || err);
                    errorMsgDiv.classList.remove('hidden');
                });
            }, 200);

        } else {
            container.classList.add('hidden');
            btnText.textContent = 'Open Live Camera Scanner for Incoming Intake';
            
            if (html5QrCode) {
                html5QrCode.stop().then(() => {
                    html5QrCode.clear();
                }).catch(err => {
                    console.error("Failed to stop scanner: ", err);
                });
            }
        }
    }

    function onScanSuccess(decodedText) {
        const cleanedCode = decodedText.trim();
        if (cleanedCode) {
            addPackageCode(cleanedCode);
            if (navigator.vibrate) {
                navigator.vibrate(100);
            }
        }
    }

    function onScanFailure(error) {}

    function addScannedCodeManually() {
        const input = document.getElementById('manual_code_input');
        const code = input.value.trim();
        if (code) {
            addPackageCode(code);
            input.value = '';
        }
    }

    function addPackageCode(code) {
        if (scannedPackages.includes(code)) {
            return;
        }
        scannedPackages.push(code);
        renderQueue();
    }

    function removePackageCode(index) {
        scannedPackages.splice(index, 1);
        renderQueue();
    }

    function renderQueue() {
        const container = document.getElementById('batchQueueContainer');
        const hiddenContainer = document.getElementById('hiddenInputsContainer');
        const countBadge = document.getElementById('queueCountBadge');
        const submitBtn = document.getElementById('submitBatchBtn');

        container.innerHTML = '';
        hiddenContainer.innerHTML = '';

        countBadge.textContent = `${scannedPackages.length} items`;

        if (scannedPackages.length === 0) {
            container.innerHTML = `<div class="p-6 text-center text-xs sm:text-sm text-slate-400" id="emptyQueueMsg">No packages scanned yet. Use camera or manual entry above.</div>`;
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-50', 'cursor-not-allowed');
            return;
        }

        submitBtn.disabled = false;
        submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');

        scannedPackages.forEach((pkg, index) => {
            const row = document.createElement('div');
            row.className = "px-4 py-2.5 flex items-center justify-between text-xs sm:text-sm bg-white dark:bg-slate-900";
            row.innerHTML = `
                <span class="font-mono font-medium text-slate-800 dark:text-slate-200 truncate pr-2">${index + 1}. ${pkg}</span>
                <button type="button" onclick="removePackageCode(${index})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold px-2 py-1 bg-rose-50 dark:bg-rose-950/50 rounded-lg transition shrink-0">Remove</button>
            `;
            container.appendChild(row);

            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'tracking_numbers[]';
            hiddenInput.value = pkg;
            hiddenContainer.appendChild(hiddenInput);
        });
    }
</script>
@endsection
